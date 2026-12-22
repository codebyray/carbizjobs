<?php

use App\Enums\NoticeTopic;
use App\Models\Employer;
use App\Models\PlanBilling;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Notifications\PortalNotice;
use App\Services\CompanyEntitlements;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Livewire\Livewire;
use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;

beforeEach(function () {
    $this->freezeSecond();
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    config(['promotions.stripe_secret' => 'sk_test_billing', 'promotions.webhook_secret' => 'whsec_billing', 'promotions.subscriptions' => true]);
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->company = Employer::factory()->active()->for($this->owner)->create(['name' => 'Summit Motors']);
    $this->pro = SubscriptionPlan::whereName('Pro')->sole();
    $this->actingAs($this->owner);
    $this->checkout = route('employer.billing.checkout', $this->company);
    $this->page = route('employer.plan', ['company' => $this->company->id]);
    $this->data = ['plan' => $this->pro->id, 'interval' => 'month', 'revision' => $this->pro->revision];
    $this->calls = [];
    $this->http = ApiRequestor::httpClient();
    $client = Mockery::mock(ClientInterface::class);
    ApiRequestor::setHttpClient($client);
    $client->shouldReceive('request')->andReturnUsing(function ($method, $url, $headers, $params) {
        $path = $method.' '.parse_url($url, PHP_URL_PATH);
        $this->calls[] = [$path, $params, $headers];
        if ($this->offline ?? false) {
            return ['{"error":{"type":"api_error","message":"Temporary error"}}', 500, []];
        }
        if ($path === 'post /v1/checkout/sessions') {
            $this->sessionData = ['object' => 'checkout.session', 'id' => 'cs_billing', 'livemode' => false, 'mode' => $params['mode'],
                'client_reference_id' => $params['client_reference_id'], 'metadata' => $params['metadata'],
                'currency' => 'usd', 'amount_total' => $params['line_items'][0]['price_data']['unit_amount'],
                'status' => 'open', 'url' => 'https://checkout.stripe.com/test'];
        }
        if ($path === 'post /v1/checkout/sessions/cs_billing/expire') {
            $this->sessionData['status'] = 'expired';
        }
        if ($path === 'post /v1/subscriptions/sub_billing') {
            $this->sub['cancel_at_period_end'] = filter_var($params['cancel_at_period_end'], FILTER_VALIDATE_BOOLEAN);
        }
        $result = match ($path) {
            'post /v1/checkout/sessions', 'get /v1/checkout/sessions/cs_billing', 'post /v1/checkout/sessions/cs_billing/expire' => $this->sessionData,
            'get /v1/checkout/sessions' => ['object' => 'list', 'data' => [], 'has_more' => false],
            'get /v1/subscriptions/sub_billing', 'post /v1/subscriptions/sub_billing' => $this->sub,
            'post /v1/billing_portal/configurations' => ['object' => 'billing_portal.configuration', 'id' => 'bpc_billing'],
            'post /v1/billing_portal/sessions' => ['object' => 'billing_portal.session', 'url' => 'https://billing.stripe.com/test'],
            default => throw new RuntimeException('Unexpected Stripe request '.$path),
        };

        return [json_encode($result), 200, []];
    });
    $this->start = function (array $options = []) {
        $this->post($this->checkout, $options + $this->data)->assertStatus(303)->assertRedirect('https://checkout.stripe.com/test');
        $this->bill = PlanBilling::sole();
        $this->returnUrl = route('employer.billing.return', [$this->company, $this->bill->reference]);
    };
    $this->manage = fn ($action) => route('employer.billing.manage', [$this->company, $this->bill->reference, $action]);
    $this->complete = function () {
        $this->sessionData = ['status' => 'complete', 'payment_status' => 'paid', 'customer' => 'cus_test', 'subscription' => 'sub_billing'] + $this->sessionData;
        $end = now()->addMonth()->timestamp;
        $this->sub = ['object' => 'subscription', 'id' => 'sub_billing', 'customer' => 'cus_test', 'status' => 'active',
            'metadata' => $this->sessionData['metadata'], 'livemode' => false, 'cancel_at_period_end' => false,
            'items' => ['object' => 'list', 'has_more' => false, 'data' => [[
                'object' => 'subscription_item', 'quantity' => 1, 'current_period_end' => $end,
                'price' => ['object' => 'price', 'id' => 'price_test', 'currency' => 'usd', 'unit_amount' => $this->bill->amount_cents,
                    'recurring' => ['interval' => $this->bill->interval, 'interval_count' => 1]],
            ]]],
            'latest_invoice' => ['object' => 'invoice', 'customer' => 'cus_test', 'status' => 'paid', 'currency' => 'usd',
                'amount_paid' => $this->bill->amount_cents, 'parent' => ['subscription_details' => ['subscription' => 'sub_billing']],
                'lines' => ['data' => [['pricing' => ['price_details' => ['price' => 'price_test']], 'period' => ['end' => $end]]]]],
        ];
    };
    $this->event = function (string $type, array $object, string $secret = 'whsec_billing', bool $live = false) {
        $body = json_encode(['object' => 'event', 'type' => $type, 'id' => 'evt_billing', 'livemode' => $live, 'data' => ['object' => $object]]);
        $time = time();
        $sig = hash_hmac('sha256', $time.'.'.$body, $secret);

        return $this->call('POST', route('stripe.webhook'), [], [], [], [
            'HTTP_STRIPE_SIGNATURE' => "t=$time,v1=$sig", 'CONTENT_TYPE' => 'application/json',
        ], $body);
    };
    $this->access = fn () => new CompanyEntitlements($this->company);
});

afterEach(function () {
    ApiRequestor::setHttpClient($this->http);
});

test('annual checkout uses the agreed catalog price and pending payments are resumable and exclusive', function () {
    $this->get($this->page)->assertOk()->assertSee('Subscribe monthly')->assertSee('Stripe test mode');
    ($this->start)(['interval' => 'year', 'amount_cents' => 50, 'customer' => 'cus_foreign']);
    [$path,$params,$headers] = $this->calls[0];
    expect($path)->toBe('post /v1/checkout/sessions')->and($params['mode'])->toBe('subscription')
        ->and($params['line_items'][0]['price_data']['recurring']['interval'])->toBe('year')
        ->and($params['line_items'][0]['price_data']['unit_amount'])->toBe(29000)
        ->and($params['subscription_data']['metadata'])->toBe($params['metadata'])
        ->and($params)->not->toHaveKey('customer')
        ->and(implode(' ', $headers))->toContain('cbj-plan-'.$this->bill->reference);
    $this->get($this->page)->assertOk()->assertSee('Continue checkout')->assertDontSee('Subscribe monthly');
    $this->post($this->checkout, $this->data)->assertSessionHasErrors('plan');
    $this->pro->forceFill(['annual_cents' => 12345, 'revision' => 2])->save();
    $this->post(($this->manage)('continue'))->assertRedirect('https://checkout.stripe.com/test');
    expect($this->calls[1][0])->toBe('get /v1/checkout/sessions/cs_billing');
    $this->get($this->returnUrl)->assertRedirect($this->page);
    expect(($this->access)()->plan->is_free)->toBeTrue();
    ($this->complete)();
    $this->get($this->returnUrl)->assertRedirect($this->page);
    expect(($this->access)()->plan->is($this->pro))->toBeTrue()
        ->and($this->bill->refresh()->amount_cents)->toBe(29000);
    $this->get($this->page)->assertOk()->assertSee('Cancel subscription')->assertSee('$290 / year');
    $this->post($this->checkout, $this->data)->assertSessionHasErrors('plan');
    $this->assertDatabaseCount('plan_billings', 1);
    $this->assertDatabaseCount('job_orders', 0);
});

test('only verified employers who own the approved company can start an available paid plan', function () {
    $this->post($this->checkout, ['interval' => 'day'] + $this->data)->assertSessionHasErrors('interval');
    $this->post($this->checkout, ['revision' => 2] + $this->data)->assertSessionHasErrors('plan');
    $this->post($this->checkout, ['plan' => SubscriptionPlan::free()->id] + $this->data)->assertSessionHasErrors('plan');
    $this->pro->forceFill(['available' => false])->save();
    $this->post($this->checkout, $this->data)->assertSessionHasErrors('plan');
    $this->post(route('employer.billing.checkout', Employer::factory()->for($this->owner)->create()), $this->data)->assertNotFound();
    $this->actingAs(User::factory()->create()->assignRole('employer'))->post($this->checkout, $this->data)->assertNotFound();
    $this->actingAs(User::factory()->create()->assignRole('candidate'))->post($this->checkout, $this->data)->assertForbidden();
    config(['promotions.subscriptions' => false]);
    $this->actingAs($this->owner)->post($this->checkout, $this->data)->assertStatus(503);
    config(['promotions.subscriptions' => true, 'promotions.stripe_secret' => 'sk_live_mock', 'promotions.allow_live' => true]);
    $this->post($this->checkout, $this->data)->assertStatus(503);
    expect($this->calls)->toBeEmpty();
});

test('signed Stripe events recover missed returns, handle renewals, failed payments and final cancellation', function () {
    ($this->start)();
    ($this->complete)();
    ($this->event)('checkout.session.completed', $this->sessionData, 'invalid')->assertBadRequest();
    ($this->event)('checkout.session.completed', $this->sessionData, live: true)->assertNoContent();
    ($this->event)('checkout.session.completed', ['id' => 'cs_other'] + $this->sessionData)->assertNoContent();
    expect(($this->access)()->plan->is_free)->toBeTrue()->and($this->calls)->toHaveCount(1);
    ($this->event)('checkout.session.completed', $this->sessionData)->assertNoContent();
    $revision = $this->bill->refresh()->revision;
    ($this->event)('checkout.session.completed', $this->sessionData)->assertNoContent();
    expect($this->bill->refresh()->revision)->toBe($revision)->and($this->bill->entitled())->toBeTrue();
    $notice = $this->owner->notifications()->where('topic', 'subscription_billing')->sole();
    $receipt = new PortalNotice(NoticeTopic::Billing, $notice->data);
    expect($receipt->isActionable($this->owner, true))->toBeTrue();
    $old = $this->sub;
    $this->sub['status'] = 'past_due';
    ($this->event)('invoice.payment_failed', $this->sub['latest_invoice'])->assertNoContent();
    expect(($this->access)()->plan->is_free)->toBeTrue();
    $this->get($this->page)->assertOk()->assertSee('Payment overdue');
    expect($receipt->isActionable($this->owner, true))->toBeFalse()
        ->and($this->owner->notifications()->where('topic', 'subscription_billing')->count())->toBe(2);
    $this->sub['status'] = 'active';
    $end = now()->addMonths(2)->timestamp;
    $this->sub['items']['data'][0]['current_period_end'] = $end;
    $this->sub['latest_invoice']['lines']['data'][0]['period']['end'] = $end;
    ($this->event)('invoice.paid', $this->sub['latest_invoice'])->assertNoContent();
    expect($this->bill->refresh()->paid_until->timestamp)->toBe($end)->and($this->bill->entitled())->toBeTrue();
    $this->sub['status'] = 'canceled';
    ($this->event)('customer.subscription.deleted', $this->sub)->assertNoContent();
    ($this->event)('customer.subscription.updated', $old)->assertNoContent();
    expect($this->bill->refresh()->closed_at)->not->toBeNull()->and(($this->access)()->plan->is_free)->toBeTrue();
    $this->get($this->page)->assertSee('Previous invoices')->assertSee('Subscribe monthly');
});

test('owner-only portal and period end cancellation preserve paid access and support resuming', function () {
    ($this->start)();
    ($this->complete)();
    $this->get($this->returnUrl)->assertRedirect($this->page);
    $other = User::factory()->create()->assignRole('employer');
    $this->actingAs($other)->get($this->returnUrl)->assertNotFound();
    $this->post(($this->manage)('portal'))->assertNotFound();
    $this->post(($this->manage)('cancel'))->assertNotFound();
    $this->actingAs($this->owner)->post(($this->manage)('portal'), ['customer' => 'cus_other'])->assertRedirect('https://billing.stripe.com/test');
    expect(collect($this->calls)->last()[1]['customer'])->toBe('cus_test');
    $this->post(($this->manage)('cancel'), ['revision' => 0])->assertSessionHasErrors('plan');
    $this->post(($this->manage)('cancel'), ['revision' => $this->bill->refresh()->revision])->assertRedirect($this->page)->assertSessionHasNoErrors();
    $this->get($this->page)->assertSee('Resume renewal');
    expect($this->bill->refresh()->entitled())->toBeTrue()->and($this->bill->cancel_at)->not->toBeNull();
    $this->post(($this->manage)('resume'), ['revision' => $this->bill->revision])->assertRedirect($this->page)->assertSessionHasNoErrors();
    expect($this->bill->refresh()->cancel_at)->toBeNull();
    config(['promotions.subscriptions' => false]);
    $this->post(($this->manage)('cancel'), ['revision' => $this->bill->revision])->assertRedirect($this->page)->assertSessionHasNoErrors();
    $this->travelTo($this->bill->refresh()->paid_until);
    expect(($this->access)()->plan->is_free)->toBeTrue();
});

test('a payment mismatch never unlocks benefits even on a complete checkout', function () {
    ($this->start)();
    ($this->complete)();
    $this->sub['latest_invoice']['amount_paid'] = 1;
    $this->get($this->returnUrl)->assertRedirect($this->page);
    expect(($this->access)()->plan->is_free)->toBeTrue()->and($this->bill->refresh()->paid_until)->toBeNull();
    $this->sub['latest_invoice']['amount_paid'] = $this->bill->amount_cents;
    $this->sub['latest_invoice']['lines']['data'][0]['period']['end'] = now()->subDay()->timestamp;
    $this->post(($this->manage)('refresh'))->assertRedirect($this->page);
    expect(($this->access)()->plan->is_free)->toBeTrue();
});

test('checkout cannot link a foreign or incorrectly priced subscription', function (string $field, mixed $value) {
    ($this->start)();
    ($this->complete)();
    $snapshot = $this->sub;
    data_set($snapshot, $field, $value);
    $this->sub = $snapshot;
    $this->get($this->returnUrl)->assertSessionHasErrors('billing');
    expect($this->bill->refresh()->subscription_id)->toBeNull()->and(($this->access)()->plan->is_free)->toBeTrue();
})->with([
    ['customer', 'cus_foreign'], ['metadata.company', '999999'], ['livemode', true],
    ['items.data.0.price.recurring.interval', 'year'], ['items.data.0.price.unit_amount', 1],
]);

test('company grants and checkout are mutually exclusive and abandoned checkouts can be canceled', function () {
    $admin = User::factory()->create()->assignRole('admin');
    $grant = ['action' => 'grant', 'plan' => $this->pro->id, 'current' => 0, 'reason' => 'Pilot company'];
    $url = route('admin.plans.assign', $this->company);
    ($this->start)();
    $this->actingAs($admin)->put($url, $grant)->assertSessionHasErrors('company');
    $this->get($url)->assertOk()->assertSee('Stripe billing')->assertDontSee('Grant access');
    $this->actingAs($this->owner)->post(($this->manage)('discard'))->assertSessionHasNoErrors();
    expect($this->bill->refresh()->closed_at)->not->toBeNull();
    $this->actingAs($admin)->put($url, $grant)->assertSessionHasNoErrors();
    $this->actingAs($this->owner)->post($this->checkout, $this->data)->assertSessionHasErrors('plan');
    $this->get($this->page)->assertSee('Complimentary access')->assertDontSee('Subscribe monthly');
});

test('network failures reuse the original checkout key and missed completions are reconciled', function () {
    $this->offline = true;
    $this->post($this->checkout, $this->data)->assertSessionHasErrors('billing');
    $this->offline = false;
    ($this->start)();
    expect(implode(' ', $this->calls[0][2]))->toContain('cbj-plan-'.$this->bill->reference);
    ($this->complete)();
    $this->travel(61)->minutes();
    $this->artisan('plans:sync')->assertSuccessful();
    expect($this->bill->refresh()->entitled())->toBeTrue();
    $this->sub['status'] = 'canceled';
    $this->artisan('plans:sync --all')->assertSuccessful();
    expect(($this->access)()->plan->is_free)->toBeTrue();
});

test('an expired reservation is released after Stripe confirms there was no session', function () {
    $this->offline = true;
    $this->post($this->checkout, $this->data)->assertSessionHasErrors('billing');
    $this->offline = false;
    $this->travel(61)->minutes();
    $this->artisan('plans:sync')->assertSuccessful();
    expect(PlanBilling::sole()->status)->toBe('expired')->and(($this->access)()->billing)->toBeNull();
});

test('owners cannot orphan an open billing agreement through account deletion', function () {
    ($this->start)();
    ($this->complete)();
    $this->get($this->returnUrl)->assertRedirect($this->page);
    Livewire::test('pages::settings.delete-user-modal')
        ->set('password', 'password')->call('deleteUser')->assertHasErrors(['password']);
    expect($this->owner->fresh())->not->toBeNull();
});
