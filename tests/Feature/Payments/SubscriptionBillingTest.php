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
use Illuminate\Support\Str;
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
        if (isset($this->lifecycle) && ($result = ($this->lifecycle)($path, $params))) {
            return [json_encode($result), 200, []];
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
    $this->activate = function (string $interval = 'month', ?SubscriptionPlan $plan = null) {
        $plan ??= $this->pro;
        ($this->start)(['plan' => $plan->id, 'revision' => $plan->revision, 'interval' => $interval]);
        ($this->complete)();
        $this->sub += ['collection_method' => 'charge_automatically', 'schedule' => null, 'pending_update' => null, 'cancel_at' => null];
        $this->sub['items']['data'][0] += ['id' => 'si_test', 'current_period_start' => now()->subDay()->timestamp];
        $this->sub['items']['data'][0]['price']['product'] = 'prod_test';
        $this->get($this->returnUrl)->assertSessionHasNoErrors();
        $this->bill->refresh();
        $this->due = 1234;
        $this->lifecycle = function ($path, $params) {
            if ($path === 'post /v1/invoices/create_preview') {
                return ['object' => 'invoice', 'customer' => 'cus_test', 'currency' => 'usd', 'livemode' => false, 'amount_due' => $this->due];
            }
            if ($path === 'post /v1/prices') {
                return $this->price = ['object' => 'price', 'id' => 'price_new', 'livemode' => false, 'currency' => 'usd',
                    'unit_amount' => (int) $params['unit_amount'], 'recurring' => $params['recurring'] + ['interval_count' => 1]];
            }
            if ($path === 'post /v1/subscriptions/sub_billing' && isset($params['items'])) {
                $this->update = $params;
                $this->sub['pending_update'] = ['expires_at' => now()->addHours(23)->timestamp];
                $this->sub['latest_invoice'] = ['id' => 'in_switch', 'amount_due' => $this->due, 'amount_paid' => 0,
                    'status' => 'open', 'billing_reason' => 'subscription_update'] + $this->sub['latest_invoice'];
                $this->sub['latest_invoice']['lines']['data'][] = ['pricing' => ['price_details' => ['price' => 'price_new']]];
                if (! ($this->paymentRequired ?? false)) {
                    ($this->settle)();
                }

                return $this->sub;
            }
            if ($path === 'post /v1/invoices/in_switch/void') {
                $this->sub['pending_update'] = null;
                $this->sub['latest_invoice']['status'] = 'void';

                return $this->sub['latest_invoice'];
            }
            if ($path === 'post /v1/subscription_schedules') {
                $this->sub['schedule'] = 'sub_sched_test';

                return $this->scheduleData = ['id' => 'sub_sched_test', 'object' => 'subscription_schedule',
                    'customer' => 'cus_test', 'subscription' => $params['from_subscription'], 'status' => 'active', 'livemode' => false,
                    'current_phase' => ['start_date' => $this->sub['items']['data'][0]['current_period_start']]];
            }
            if ($path === 'post /v1/subscription_schedules/sub_sched_test') {
                if ($this->interruptSchedule ?? false) {
                    $this->scheduleData['phases'] = [$params['phases'][0]];
                    throw new UnexpectedValueException('Schedule setup interrupted');
                }

                return $this->scheduleData = $params + $this->scheduleData;
            }
            if ($path === 'get /v1/subscription_schedules/sub_sched_test') {
                return $this->scheduleData;
            }
            if ($path === 'post /v1/subscription_schedules/sub_sched_test/release') {
                $this->sub['schedule'] = null;

                return $this->scheduleData;
            }

            return null;
        };
    };
    $this->settle = function () {
        $this->sub['pending_update'] = null;
        $this->sub['items']['data'][0]['price'] = $this->price;
        $end = $this->price['recurring']['interval'] === 'year' ? now()->addYear()->timestamp : now()->addMonth()->timestamp;
        $this->sub['items']['data'][0]['current_period_end'] = $end;
        $this->sub['latest_invoice'] = ['status' => 'paid', 'amount_paid' => $this->due, 'amount_due' => $this->due] + $this->sub['latest_invoice'];
        $this->sub['latest_invoice']['lines']['data'][1] = ['pricing' => ['price_details' => ['price' => 'price_new']], 'period' => ['end' => $end]];
    };
    $this->review = function (string $name = 'Premium', string $interval = 'month') {
        $plan = SubscriptionPlan::whereName($name)->sole();
        $this->post(($this->manage)('preview'), ['plan' => $plan->id, 'plan_revision' => $plan->revision,
            'revision' => $this->bill->revision, 'interval' => $interval, 'due' => 1])->assertSessionHasNoErrors()->assertRedirect($this->page.'#change-review');
        $quote = session('plan_change.'.$this->bill->reference);
        $this->get($this->page)->assertOk()->assertSee('Review plan change')->assertSee($quote['id'])->assertDontSee('sub_billing');

        return ['revision' => $this->bill->revision, 'quote' => $quote['id']];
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

test('a failed signed delivery is retryable and replay never grants the plan twice', function () {
    ($this->start)();
    ($this->complete)();
    $this->offline = true;
    ($this->event)('checkout.session.completed', $this->sessionData)->assertServerError();
    $this->assertDatabaseHas('platform_signals', ['name' => 'stripe:exception', 'successful' => false]);
    expect($this->bill->refresh()->entitled())->toBeFalse();
    $this->assertDatabaseCount('plan_renewals', 0);

    $this->offline = false;
    ($this->event)('checkout.session.completed', $this->sessionData)->assertNoContent();
    ($this->event)('checkout.session.completed', $this->sessionData)->assertNoContent();
    expect($this->bill->refresh()->entitled())->toBeTrue();
    $this->assertDatabaseCount('plan_renewals', 1);
    expect($this->owner->notifications()->where('topic', 'subscription_billing')->count())->toBe(1);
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

test('prorated upgrades and monthly to annual switches require a fresh matching preview and a paid invoice', function ($name, $interval, $cents) {
    ($this->activate)();
    $this->get($this->page)->assertOk()->assertSee('Review Premium')->assertSee('Review annual billing');
    $data = ($this->review)($name, $interval);
    expect(isset($this->price))->toBeFalse();
    $at = now()->timestamp;
    $this->travel(20)->seconds();
    $this->post(($this->manage)('change'), $data + ['due' => 1])->assertSessionHasNoErrors();
    expect($this->update['payment_behavior'])->toBe('pending_if_incomplete')
        ->and($this->update['proration_behavior'])->toBe('always_invoice')
        ->and($this->update['proration_date'])->toBe($at)
        ->and($this->update['items'][0]['id'])->toBe('si_test')
        ->and($this->bill->refresh()->amount_cents)->toBe($cents)
        ->and($this->bill->interval)->toBe($interval)
        ->and($this->bill->pending_change)->toBeNull()
        ->and(($this->access)()->plan->name)->toBe($name);
    $this->post(($this->manage)('change'), $data)->assertSessionHasErrors('plan');
    $this->post(($this->manage)('refresh'))->assertSessionHasNoErrors();
    expect($this->bill->refresh()->entitled())->toBeTrue();
})->with([['Premium', 'month', 7900], ['Pro', 'year', 29000]]);

test('tampered, stale or repriced reviews never mutate the subscription', function (string $reason) {
    ($this->activate)();
    $data = ($this->review)();
    match ($reason) {
        'token' => $data['quote'] = (string) Str::uuid(),
        'expired' => $this->travel(6)->minutes(),
        'catalog' => SubscriptionPlan::whereName('Premium')->increment('revision'),
        'stripe' => $this->due++,
    };
    $this->post(($this->manage)('change'), $data)->assertSessionHasErrors('plan');
    expect($this->bill->refresh()->pending_change)->toBeNull()->and(isset($this->update))->toBeFalse();
})->with(['token', 'expired', 'catalog', 'stripe']);

test('open upgrade invoices keep old benefits until payment or can be discarded', function (bool $undo) {
    ($this->activate)();
    $this->paymentRequired = true;
    $this->post(($this->manage)('change'), ($this->review)())->assertSessionHasNoErrors();
    expect(($this->access)()->plan->name)->toBe('Pro')->and($this->bill->refresh()->pending_change['state'])->toBe('payment');
    $this->get($this->page)->assertSee('Update payment method and pay invoice')->assertSee('Undo plan change');
    if ($undo) {
        $this->post(($this->manage)('undo'), ['revision' => $this->bill->revision])->assertSessionHasNoErrors();
    } else {
        ($this->settle)();
        ($this->event)('customer.subscription.pending_update_applied', $this->sub)->assertNoContent();
    }
    expect(($this->access)()->plan->name)->toBe($undo ? 'Pro' : 'Premium')->and($this->bill->refresh()->pending_change)->toBeNull();
})->with([true, false]);

test('downgrades and annual to monthly switches preserve the original paid term and can be reversed', function (string $from, string $interval, bool $undo) {
    ($this->activate)($interval, SubscriptionPlan::whereName($from)->sole());
    $renewal = $this->bill->paid_until;
    $this->post(($this->manage)('change'), ($this->review)('Pro'))->assertSessionHasNoErrors();
    $this->get($this->page)->assertSee('Plan change scheduled')->assertSee('Undo plan change')->assertDontSee('Cancel subscription');
    expect($this->bill->refresh()->pending_change['state'])->toBe('scheduled')
        ->and(($this->access)()->plan->name)->toBe($from)
        ->and($this->scheduleData['phases'][1]['start_date'])->toBe($renewal->timestamp)
        ->and($this->scheduleData['phases'][1]['items'][0]['price'])->toBe('price_new');
    $this->post(($this->manage)('cancel'), ['revision' => $this->bill->revision])->assertSessionHasErrors('plan');
    if ($undo) {
        $this->post(($this->manage)('undo'), ['revision' => $this->bill->revision])->assertSessionHasNoErrors();
        expect($this->bill->refresh()->interval)->toBe($interval);
    } else {
        $this->travelTo($renewal->subDays(5));
        $this->artisan('notifications:remind')->assertSuccessful();
        expect($this->owner->notifications()->latest('id')->get()->pluck('data.message')->implode(' '))->toContain('Pro renews')->toContain('$29 / month');
        $this->travelTo($renewal->addMinute());
        $this->due = 2900;
        ($this->settle)();
        $this->sub['items']['data'][0]['current_period_start'] = $renewal->timestamp;
        $this->sub['latest_invoice']['status'] = 'open';
        ($this->event)('customer.subscription.updated', $this->sub)->assertNoContent();
        expect(($this->access)()->plan->is_free)->toBeTrue();
        $this->sub['latest_invoice']['status'] = 'paid';
        ($this->event)('invoice.paid', $this->sub['latest_invoice'])->assertNoContent();
        expect(($this->access)()->plan->name)->toBe('Pro')->and($this->bill->refresh()->interval)->toBe('month');
    }
    expect($this->sub['schedule'])->toBeNull()->and($this->bill->refresh()->pending_change)->toBeNull();
})->with([['Premium', 'month', false], ['Pro', 'year', true]]);

test('billing reminders respect dry runs and deduplicate renewal and overdue notices', function () {
    ($this->activate)();
    $this->travelTo($this->bill->paid_until->subDays(6));
    $this->artisan('notifications:remind --dry-run')->assertSuccessful();
    expect($this->owner->notifications()->count())->toBe(1);
    $this->artisan('notifications:remind')->assertSuccessful();
    $this->artisan('notifications:remind')->assertSuccessful();
    expect($this->owner->notifications()->count())->toBe(2);
    $this->sub['status'] = 'past_due';
    ($this->event)('invoice.payment_failed', $this->sub['latest_invoice'])->assertNoContent();
    $this->travel(25)->hours();
    $this->artisan('notifications:remind')->assertSuccessful();
    $this->artisan('notifications:remind')->assertSuccessful();
    expect($this->owner->notifications()->count())->toBe(4);
    $this->sub['status'] = 'active';
    ($this->event)('invoice.paid', $this->sub['latest_invoice'])->assertNoContent();
    expect($this->bill->refresh()->payment_failed_at)->toBeNull();
});

test('interrupted schedule setup releases only the schedule created by this request', function (bool $replaced) {
    ($this->activate)('year');
    $this->interruptSchedule = true;
    $this->post(($this->manage)('change'), ($this->review)('Pro'))->assertSessionHasErrors('billing');
    expect($this->bill->refresh()->pending_change['state'])->toBe('processing');
    $this->post(($this->manage)('refresh'))->assertSessionHasNoErrors();
    expect($this->sub['schedule'])->toBe('sub_sched_test');
    $this->travel(16)->minutes();
    if ($replaced) {
        $this->scheduleData['id'] = 'sub_sched_other';
        $this->artisan('plans:sync')->assertFailed();
        expect($this->sub['schedule'])->toBe('sub_sched_test');
    } else {
        $this->artisan('plans:sync')->assertSuccessful();
        expect($this->bill->refresh()->pending_change)->toBeNull()->and($this->sub['schedule'])->toBeNull();
    }
    expect(($this->access)()->plan->name)->toBe('Pro');
})->with([true, false]);

test('a mismatched paid invoice cannot activate a new tier even if Stripe has switched the price', function () {
    ($this->activate)();
    $this->paymentRequired = true;
    $this->post(($this->manage)('change'), ($this->review)())->assertSessionHasNoErrors();
    ($this->settle)();
    $this->sub['latest_invoice']['amount_paid'] = 1;
    ($this->event)('invoice.paid', $this->sub['latest_invoice'])->assertNoContent();
    expect(($this->access)()->plan->name)->toBe('Pro');
    $this->sub['latest_invoice']['amount_paid'] = $this->due;
    ($this->event)('invoice.paid', $this->sub['latest_invoice'])->assertNoContent();
    expect(($this->access)()->plan->name)->toBe('Premium');
});

test('no-op changes and changes by other owners or during a sales pause are blocked', function () {
    ($this->activate)();
    $data = ['plan' => $this->pro->id, 'plan_revision' => $this->pro->revision, 'revision' => $this->bill->revision, 'interval' => 'month'];
    $this->post(($this->manage)('preview'), $data)->assertSessionHasErrors('plan');
    $review = ($this->review)();
    $this->actingAs(User::factory()->create()->assignRole('employer'));
    $this->post(($this->manage)('change'), $review)->assertNotFound();
    $this->actingAs($this->owner);
    config(['promotions.subscriptions' => false]);
    $this->post(($this->manage)('change'), $review)->assertForbidden();
    expect(isset($this->price))->toBeFalse();
});

test('expired Stripe updates restore the original renewal without a second payment', function () {
    ($this->activate)();
    $this->paymentRequired = true;
    $this->post(($this->manage)('change'), ($this->review)())->assertSessionHasNoErrors();
    $this->sub['pending_update'] = null;
    $this->sub['latest_invoice']['status'] = 'void';
    ($this->event)('customer.subscription.pending_update_expired', $this->sub)->assertNoContent();
    expect($this->bill->refresh()->pending_change)->toBeNull()->and($this->bill->canChange())->toBeTrue()
        ->and(($this->access)()->plan->name)->toBe('Pro');
});

test('confirmed cancellation requests capture optional reasons exactly once and track resumption', function () {
    ($this->activate)();
    $this->get($this->page)->assertSee('Why are you canceling?')->assertSee('form="subscription-cancel"', false);
    $revision = $this->bill->revision;
    $this->post(($this->manage)('cancel'), ['revision' => $revision, 'reason' => 'arbitrary text'])->assertSessionHasErrors('reason');
    $this->assertDatabaseCount('plan_cancellations', 0);
    $this->post(($this->manage)('cancel'), ['revision' => $revision, 'reason' => 'cost'])->assertSessionHasNoErrors();
    ($this->event)('customer.subscription.updated', $this->sub)->assertNoContent();
    $this->assertDatabaseCount('plan_cancellations', 1);
    $this->assertDatabaseHas('plan_cancellations', ['reason' => 'cost', 'resumed_at' => null]);
    $this->post(($this->manage)('resume'), ['revision' => $this->bill->refresh()->revision])->assertSessionHasNoErrors();
    $this->assertDatabaseMissing('plan_cancellations', ['resumed_at' => null]);
    $this->post(($this->manage)('cancel'), ['revision' => $this->bill->refresh()->revision])->assertSessionHasNoErrors();
    $this->assertDatabaseHas('plan_cancellations', ['reason' => null, 'resumed_at' => null]);
    $this->assertDatabaseCount('plan_cancellations', 2);
    $this->actingAs(User::factory()->create()->assignRole('admin'));
    $report = $this->get(route('admin.analytics.conversions'))->assertOk()->assertSee('Too expensive')->assertSee('No reason given');
    expect($report->viewData('current'))->toMatchArray(['cancellations' => 2, 'resumed' => 1]);
});

test('a verified extension counts one renewal while a mid-term switch replaces the due date', function () {
    ($this->activate)();
    $this->assertDatabaseCount('plan_renewals', 1);
    $this->post(($this->manage)('change'), ($this->review)('Pro', 'year'))->assertSessionHasNoErrors();
    $this->assertDatabaseCount('plan_renewals', 1);
    $due = $this->bill->refresh()->paid_until;
    $this->assertDatabaseHas('plan_renewals', ['due_at' => $due, 'renewed_at' => null]);
    $this->travelTo($due->addHour());
    $this->sub['status'] = 'past_due';
    ($this->event)('invoice.payment_failed', $this->sub['latest_invoice'])->assertNoContent();
    $this->assertDatabaseHas('plan_renewals', ['due_at' => $due, 'renewed_at' => null]);
    $this->sub['status'] = 'active';
    $this->due = 29000;
    ($this->settle)();
    ($this->event)('invoice.paid', $this->sub['latest_invoice'])->assertNoContent();
    ($this->event)('invoice.paid', $this->sub['latest_invoice'])->assertNoContent();
    $this->assertDatabaseCount('plan_renewals', 2);
    $this->assertDatabaseMissing('plan_renewals', ['due_at' => $due, 'renewed_at' => null]);
    $this->actingAs(User::factory()->create()->assignRole('admin'));
    expect($this->get(route('admin.analytics.conversions'))->viewData('current'))->toMatchArray(['due' => 1, 'renewed' => 1]);
});
