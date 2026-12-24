<?php

use App\Enums\ListingStatus;
use App\Enums\PromotionType;
use App\Models\Employer;
use App\Models\JobListing;
use App\Models\JobOrder;
use App\Models\JobPromotion;
use App\Models\PlanBilling;
use App\Models\PlatformSetting;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\CompanyEntitlements;
use App\Services\RevenueAnalytics;
use App\Services\StripeCheckout;
use Carbon\CarbonImmutable;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Str;
use Stripe\Checkout\Session;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-31 23:45:00 UTC'));
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    config(['promotions.stripe_secret' => '', 'promotions.webhook_secret' => '']);
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->company = Employer::factory()->active()->for($this->owner)->create(['name' => 'Summit Motors']);
    $this->newJob = fn (string $title, ?Employer $company = null) => JobListing::factory()->published()->for($company ?? $this->company)
        ->create(['title' => $title, 'workplace' => 'remote', 'city' => null, 'state_code' => null, 'zip_code' => null]);
    $this->job = ($this->newJob)('Warranty claims lead');
    $this->pro = SubscriptionPlan::whereName('Pro')->sole();
    $this->grant = fn () => $this->company->planGrants()->forceCreate(['subscription_plan_id' => $this->pro->id, 'starts_at' => now()]);
    $this->url = fn (string $type, ?JobListing $job = null) => route('employer.orders.redeem', [$job ?? $this->job, $type]);
    $this->form = fn (string $type, int $number = 1, ?JobListing $job = null) => [
        'company' => ($job ?? $this->job)->employer_id, 'month' => now('UTC')->format('Y-m'), 'number' => $number,
        'published' => ($job ?? $this->job)->published_at->timestamp, 'days' => PromotionType::from($type)->days(),
    ];
    $this->balance = fn (string $type) => (new CompanyEntitlements($this->company))->promotionCredits()[$type];
    $this->show = route('employer.listings.show', $this->job);
    $this->plan = route('employer.plan', ['company' => $this->company->id]);
    $this->actingAs($this->owner);
});

test('each credit activates the existing placement without Stripe, cash revenue or a payment receipt', function (string $type, int $limit) {
    ($this->grant)();
    $this->get($this->show)->assertOk()->assertSee('Use 1 credit')->assertSee(($this->url)($type))
        ->assertSee('data-confirm=', false)->assertDontSee(route('employer.orders.checkout', [$this->job, 'bump']).'"', false);
    $this->post(($this->url)($type), ($this->form)($type) + ['amount_cents' => 5000, 'duration_days' => 99])
        ->assertRedirect($this->show.'#upgrades')->assertSessionHas('notice');
    $order = JobOrder::sole();
    expect($order->amount_cents)->toBe(0)->and($order->reference)->toBeNull()->and($order->paid_at)->toBeNull()
        ->and($order->checkout_id)->toBeNull()->and($order->statusLabel())->toBe('Credit redeemed')
        ->and($order->credit_employer_id)->toBe($this->company->id)->and($order->credit_number)->toBe(1)
        ->and($order->promotion->ends_at->eq($type === 'bump' ? $this->job->expires_at : now()->addDays(7)))->toBeTrue()
        ->and(($this->balance)($type))->toBe(['limit' => $limit, 'used' => 1, 'remaining' => $limit - 1])
        ->and(JobListing::promoted(PromotionType::from($type))->sole()->id)->toBe($this->job->id)
        ->and((new RevenueAnalytics(30))->report()['current']['orders'])->toBe(0);
    $this->get($this->plan)->assertOk()->assertSee('Monthly promotion credits')->assertSee('Credit history (1)')
        ->assertSee('Warranty claims lead')->assertSee('Feb 1, 2027');
    $this->get(route('employer.orders.index'))->assertOk()->assertDontSee('Warranty claims lead');
    $this->actingAs(User::factory()->create()->assignRole('admin'))->get(route('admin.plans.company', $this->company))
        ->assertOk()->assertSee('Credit history (1)')->assertSee('Warranty claims lead');
})->with([['featured', 1], ['highlighted', 2], ['bump', 3]]);

test('credits use the company allowance even with recruiting limits off and preserve usage through plan changes', function () {
    $url = ($this->url)('featured');
    $data = ($this->form)('featured');
    $this->get($this->show)->assertOk()->assertDontSee('Use 1 credit');
    $this->post($url, $data)->assertSessionHasErrors('credit');
    $grant = ($this->grant)();
    $this->post($url, $data)->assertSessionHas('notice');
    $second = ($this->newJob)('Diesel technician');
    $next = ($this->form)('featured', 2, $second);
    $this->post(($this->url)('featured', $second), $next)->assertSessionHasErrors('credit');
    $grant->forceFill(['subscription_plan_id' => SubscriptionPlan::whereName('Premium')->sole()->id])->save();
    expect(($this->balance)('featured')['remaining'])->toBe(3);
    $this->post(($this->url)('featured', $second), $next)->assertSessionHas('notice');
    $grant->forceFill(['revoked_at' => now()])->save();
    ($this->grant)();
    expect(($this->balance)('featured'))->toBe(['limit' => 1, 'used' => 2, 'remaining' => 0])
        ->and(JobPromotion::active()->count())->toBe(2);
    $this->get($this->plan)->assertSee('Credit history (2)')->assertSee('2 used');
});

test('annual subscriptions replenish at UTC midnight with no carryover and stop earning access when overdue', function () {
    $billing = PlanBilling::forceCreate([
        'employer_id' => $this->company->id, 'user_id' => $this->owner->id, 'reference' => Str::uuid(),
        'subscription_plan_id' => $this->pro->id, 'plan_name' => 'Pro', 'interval' => 'year', 'amount_cents' => 29000,
        'status' => 'active', 'live' => false, 'paid_until' => now()->addYear(), 'checkout_expires_at' => now(),
    ]);
    $stale = ($this->form)('highlighted');
    $this->post(($this->url)('highlighted'), $stale)->assertSessionHas('notice');
    $this->travel(15)->minutes();
    expect(($this->balance)('highlighted'))->toBe(['limit' => 2, 'used' => 0, 'remaining' => 2])
        ->and(JobPromotion::active()->count())->toBe(1);
    $other = ($this->newJob)('Shop foreman');
    $url = ($this->url)('highlighted', $other);
    $current = ($this->form)('highlighted', 1, $other);
    $this->post($url, ['month' => $stale['month']] + $current)->assertSessionHasErrors('credit');
    $this->post($url, $current)->assertSessionHas('notice');
    $billing->forceFill(['status' => 'past_due'])->save();
    $this->post(($this->url)('bump'), ($this->form)('bump'))->assertSessionHasErrors('credit');
    expect(JobPromotion::active()->count())->toBe(2)->and(($this->balance)('bump')['remaining'])->toBe(0);
});

test('replayed or stale confirmations and conflicting placements never consume a second credit', function () {
    $this->travel(1)->days();
    ($this->grant)();
    $url = ($this->url)('bump');
    $data = ($this->form)('bump');
    foreach (['number' => 2, 'company' => 999, 'days' => 7, 'published' => 1] as $key => $value) {
        $this->post($url, [$key => $value] + $data)->assertSessionHasErrors('credit');
    }
    $this->post($url, $data)->assertSessionHas('notice');
    $this->post($url, ($this->form)('bump', 2))->assertSessionHasErrors('credit');
    $this->travel(1)->days();
    $this->post($url, $data)->assertSessionHasErrors('credit');
    $this->post($url, ($this->form)('bump', 2))->assertSessionHas('notice');
    $this->post(($this->url)('featured'), ($this->form)('featured'))->assertSessionHas('notice');
    $this->post(($this->url)('highlighted'), ($this->form)('highlighted'))->assertSessionHasErrors('credit');
    expect(JobOrder::count())->toBe(3);
});

test('owner permissions, listing eligibility and platform controls protect direct redemption', function () {
    ($this->grant)();
    $url = ($this->url)('highlighted');
    $data = ($this->form)('highlighted');
    $this->actingAs(User::factory()->create()->assignRole('employer'))->post($url, $data)->assertForbidden();
    $this->get($this->plan)->assertNotFound();
    $this->actingAs($this->owner);
    $this->post(($this->url)('unknown'), $data)->assertNotFound();
    $this->job->forceFill(['expires_at' => now()->addDays(3)])->save();
    $this->post($url, $data)->assertSessionHasErrors('credit');
    $this->job->forceFill(['status' => ListingStatus::Draft])->save();
    $this->post($url, $data)->assertForbidden();
    $other = ($this->newJob)('Shop foreman');
    PlatformSetting::findOrFail(1)->forceFill(['options' => ['paid_upgrades' => false]])->save();
    request()->attributes->remove(PlatformSetting::class);
    $this->post(($this->url)('bump', $other), ($this->form)('bump', 1, $other))->assertSessionHasErrors('credit');
    expect(JobOrder::count())->toBe(0);
});

test('pending payments block spending and closing a job revokes placement without refunding a credit', function () {
    ($this->grant)();
    config(['promotions.stripe_secret' => 'sk_test_mock', 'promotions.webhook_secret' => 'whsec_mock']);
    $this->mock(StripeCheckout::class)->shouldReceive('create')->once()->andReturn(Session::constructFrom([
        'id' => 'cs_pending', 'status' => 'open', 'url' => 'https://checkout.stripe.com/test',
    ]));
    $checkout = route('employer.orders.checkout', [$this->job, 'featured']);
    $this->get($this->show)->assertSee('Use 1 credit')->assertSee('Pay $19');
    $this->post($checkout)->assertStatus(303);
    $url = ($this->url)('featured');
    $data = ($this->form)('featured');
    $this->post($url, $data)->assertSessionHasErrors('credit');
    JobOrder::sole()->forceFill(['cancelled_at' => now()])->save();
    $this->post($url, $data)->assertSessionHas('notice');
    $this->post($checkout)->assertSessionHasErrors('upgrade');
    $this->post(route('employer.listings.unpublish', $this->job))->assertRedirect();
    expect(JobPromotion::sole()->revoked_at)->not->toBeNull()
        ->and(($this->balance)('featured')['remaining'])->toBe(0);
    $this->job->refresh()->forceFill(['title' => 'New listing title'])->save();
    $this->get($this->plan)->assertSee('Warranty claims lead')->assertSee('Ended');
});

test('companies with the same owner have independent balances, paginated histories and permissions', function () {
    $grant = ($this->grant)();
    $grant->forceFill(['subscription_plan_id' => SubscriptionPlan::whereName('Premium')->sole()->id])->save();
    $second = Employer::factory()->active()->for($this->owner)->create(['name' => 'Downtown Auto']);
    $second->planGrants()->forceCreate(['subscription_plan_id' => $this->pro->id, 'starts_at' => now()]);
    for ($i = 1; $i <= 6; $i++) {
        $job = ($this->newJob)('Mechanic opening '.$i);
        $this->post(($this->url)('bump', $job), ($this->form)('bump', $i, $job))->assertSessionHas('notice');
    }
    $other = ($this->newJob)('Parts specialist', $second);
    $this->post(($this->url)('bump', $other), ($this->form)('bump', 1, $other))->assertSessionHas('notice');
    $this->get($this->plan)->assertOk()->assertSee('Credit history (6)')->assertSee('Mechanic opening 6')
        ->assertDontSee('Mechanic opening 1')->assertDontSee('Parts specialist');
    $this->get($this->plan.'&credits=2')->assertOk()->assertSee('Mechanic opening 1')->assertDontSee('Parts specialist');
    $this->get(route('employer.plan', ['company' => $second->id]))->assertOk()->assertSee('Parts specialist')
        ->assertSee('Credit history (1)')->assertDontSee('Mechanic opening');
    expect(($this->balance)('bump')['remaining'])->toBe(4)
        ->and((new CompanyEntitlements($second))->promotionCredits()['bump']['remaining'])->toBe(2);
    $this->owner->roles()->first()->revokePermissionTo('subscription.own.update');
    $this->actingAs($this->owner->fresh())->get($this->show)->assertOk()->assertDontSee('Use 1 credit');
    $this->post(($this->url)('featured'), ($this->form)('featured'))->assertForbidden();
});
