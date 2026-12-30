<?php

use App\Actions\ChangePlan;
use App\Actions\StartPlanCheckout;
use App\Actions\StartPromotion;
use App\Actions\SyncPlanBilling;
use App\Enums\PromotionType;
use App\Models\Employer;
use App\Models\JobListing;
use App\Models\JobOrder;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\StripeBilling;
use App\Services\StripeCheckout;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Stripe\StripeClient;
use Tests\InMemoryTestCase;

uses(InMemoryTestCase::class);

beforeEach(function () {
    $key = config('promotions.stripe_secret');
    if (getenv('CBJ_VERIFY_STRIPE') !== '1' || ! app()->environment('testing')
        || ! str_starts_with((string) $key, 'sk_test_') || config('promotions.allow_live')) {
        throw new RuntimeException('Use composer verify:stripe with a sandbox key and live mode off.');
    }
    config(['promotions.subscriptions' => true, 'promotions.webhook_secret' => 'whsec_'.Str::random(32)]);
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    $this->owner = User::factory()->create(['email' => 'owner@example.invalid'])->assignRole('employer');
    $this->company = Employer::factory()->active()->for($this->owner)->create();
    $this->actingAs($this->owner);
    $this->plan = SubscriptionPlan::catalog()->where('is_free', false)->orderBy('monthly_cents')->firstOrFail();
    $this->bill = app(StartPlanCheckout::class)->reserve($this->owner, $this->company->id, [
        'plan' => $this->plan->id, 'revision' => $this->plan->revision, 'interval' => 'month',
    ]);
    $this->stripe = new StripeClient($key);
    // Exercise the real route with sandbox objects and a signature scoped to this run.
    $this->deliver = function (string $type, $object) {
        $payload = json_encode(['object' => 'event', 'id' => 'evt_verification_'.$object->id,
            'type' => $type, 'livemode' => false, 'data' => ['object' => $object->toArray()]], JSON_THROW_ON_ERROR);
        $timestamp = time();
        $signature = hash_hmac('sha256', $timestamp.'.'.$payload, config('promotions.webhook_secret'));
        $this->call('POST', route('stripe.webhook'), [], [], [], [
            'HTTP_STRIPE_SIGNATURE' => "t=$timestamp,v1=$signature", 'CONTENT_TYPE' => 'application/json',
        ], $payload)->assertNoContent();
    };
    $this->sync = app(SyncPlanBilling::class);
    $this->billing = app(StripeBilling::class);
});

test('sandbox creates, resumes and expires one-time and subscription Checkout sessions', function () {
    $job = JobListing::factory()->published()->for($this->company)->create([
        'workplace' => 'remote', 'city' => null, 'zip_code' => null, 'state_code' => null,
    ]);
    $gateway = app(StripeCheckout::class);
    $start = fn () => app(StartPromotion::class)->handle($job, PromotionType::Highlighted, $gateway);
    $session = $start();
    try {
        expect($session->livemode)->toBeFalse()->and($session->status)->toBe('open')
            ->and($session->amount_total)->toBe(JobOrder::sole()->amount_cents)
            ->and($start()->id)->toBe($session->id);
    } finally {
        $expired = $gateway->expire(JobOrder::sole());
    }
    ($this->deliver)('checkout.session.expired', $expired);
    ($this->deliver)('checkout.session.expired', $expired);
    expect(JobOrder::sole()->cancelled_at)->not->toBeNull();
    $this->assertDatabaseCount('job_promotions', 0);

    $bill = $this->bill;
    try {
        $url = $this->sync->checkout($bill);
        expect(str_starts_with((string) $url, 'https://checkout.stripe.com/'))->toBeTrue()
            ->and($this->sync->checkout($bill) === $url)->toBeTrue();
    } finally {
        if ($bill->checkout_id) {
            $this->billing->expire($bill->checkout_id);
        }
    }
    $this->sync->refresh($bill);
    expect($bill->status)->toBe('expired')->and($bill->entitled())->toBeFalse();
});

test('sandbox invoices unlock a plan, upgrade, renew and cancel on a test clock', function () {
    $api = $this->stripe;
    $bill = $this->bill;
    $clocks = $api->testHelpers->testClocks;
    $clock = $clocks->create(['frozen_time' => time(), 'name' => 'Car Business Jobs verification']);
    $advance = function (int $time) use ($clocks, $clock) {
        $clocks->advance($clock->id, ['frozen_time' => $time]);
        for ($i = 0; $i < 45; $i++) {
            sleep(2);
            if ($clocks->retrieve($clock->id)->status === 'ready') {
                $this->travelTo(now()->setTimestamp($time));

                return;
            }
        }
        throw new RuntimeException('Sandbox clock did not finish advancing.');
    };
    $prices = [];
    try {
        $customer = $api->customers->create(['test_clock' => $clock->id, 'payment_method' => 'pm_card_visa',
            'description' => 'Car Business Jobs sandbox verification']);
        $card = $api->paymentMethods->all(['customer' => $customer->id, 'type' => 'card'])->data[0];
        $prices[] = $this->billing->changePrice($bill, ['name' => $bill->plan_name, 'interval' => 'month',
            'cents' => $bill->amount_cents, 'id' => $bill->reference]);

        // Clock-bound customers use the subscription API. Never fabricate a successful Checkout return.
        $subscription = $api->subscriptions->create([
            'customer' => $customer->id, 'default_payment_method' => $card->id, 'items' => [['price' => $prices[0]]],
            'metadata' => ['cbj_billing' => $bill->reference, 'company' => (string) $bill->employer_id,
                'plan' => (string) $bill->subscription_plan_id],
        ]);
        $bill->forceFill(['subscription_id' => $subscription->id, 'customer_id' => $customer->id])->save();
        ($this->deliver)('customer.subscription.created', $subscription);
        ($this->deliver)('customer.subscription.created', $subscription);
        expect($bill->refresh()->entitled())->toBeTrue();

        $higher = SubscriptionPlan::catalog()->where('monthly_cents', '>', $this->plan->monthly_cents)
            ->orderBy('monthly_cents')->firstOrFail();
        $this->travelTo(now()->setTimestamp($clock->frozen_time));
        $change = app(ChangePlan::class);
        $quote = $change->preview($bill, ['plan' => $higher->id, 'plan_revision' => $higher->revision, 'interval' => 'month']);
        $change->confirm($bill, $quote);
        expect($bill->subscription_plan_id)->toBe($higher->id)->and($bill->entitled())->toBeTrue();
        $prices[] = $bill->price_id;

        $end = $bill->paid_until->timestamp;
        $advance($end + 7200);
        $this->artisan('plans:sync --all')->assertSuccessful();
        $this->artisan('plans:sync --all')->assertSuccessful();
        expect($bill->refresh()->paid_until->timestamp)->toBeGreaterThan($end)
            ->and(DB::table('plan_renewals')->whereNotNull('renewed_at')->count())->toBe(1);

        $this->billing->renewal($bill, true);
        $this->sync->refresh($bill);
        expect($bill->cancel_at)->not->toBeNull()->and($bill->entitled())->toBeTrue();
        $advance($bill->paid_until->timestamp + 60);
        $this->sync->refresh($bill);
        expect($bill->status)->toBe('canceled')->and($bill->entitled())->toBeFalse();
    } finally {
        $this->travelBack();
        $clocks->delete($clock->id);
        $bill->refresh();
        foreach (array_unique(array_filter([...$prices, $bill->price_id, $bill->pending_change['price'] ?? null])) as $id) {
            // A new product's default price cannot be archived independently.
            $price = $api->prices->retrieve($id);
            $api->products->update($price->product, ['active' => false]);
        }
    }
});
