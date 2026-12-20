<?php

use App\Enums\ListingStatus;
use App\Enums\PromotionType;
use App\Models\Employer;
use App\Models\JobListing;
use App\Models\JobOrder;
use App\Models\JobPromotion;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Services\StripeCheckout;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Stripe\Checkout\Session;

beforeEach(function () {
    $this->freezeSecond();
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    config(['promotions.stripe_secret' => 'sk_test_mock', 'promotions.webhook_secret' => 'whsec_mock']);
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->company = Employer::factory()->active()->for($this->owner)->create();
    $this->remote = ['workplace' => 'remote', 'city' => null, 'zip_code' => null, 'state_code' => null];
    $this->job = JobListing::factory()->for($this->company)->published()->create($this->remote + [
        'title' => 'Warranty claims lead', 'published_at' => now()->subDays(4),
    ]);
    $this->actingAs($this->owner);
    $this->gateway = $this->mock(StripeCheckout::class);
    $this->gateway->shouldReceive('create')->byDefault()->andReturnUsing(fn ($order) => Session::constructFrom([
        'id' => 'cs_test_'.$order->id, 'status' => 'open', 'url' => 'https://checkout.stripe.com/test',
    ]));
    $this->checkout = fn ($type = 'highlighted') => route('employer.orders.checkout', [$this->job, $type]);
    $this->start = function ($type = 'highlighted') {
        $this->post(($this->checkout)($type), ['amount_cents' => 1, 'currency' => 'CAD', 'duration_days' => 365])
            ->assertStatus(303)->assertRedirect('https://checkout.stripe.com/test');

        return JobOrder::latest('id')->firstOrFail();
    };
    $this->session = fn ($order) => [
        'object' => 'checkout.session', 'id' => $order->checkout_id, 'livemode' => false,
        'mode' => 'payment', 'status' => 'complete', 'payment_status' => 'paid',
        'client_reference_id' => $order->reference, 'amount_total' => $order->amount_cents,
        'currency' => 'usd', 'payment_intent' => 'pi_'.$order->id,
        'metadata' => ['cbj_order' => $order->reference, 'upgrade' => $order->type->value],
    ];
    $this->event = function (array $object, string $type = 'checkout.session.completed', string $secret = 'whsec_mock') {
        $body = json_encode(['object' => 'event', 'id' => 'evt_test', 'type' => $type, 'livemode' => false, 'data' => ['object' => $object]]);
        $timestamp = time();
        $signature = hash_hmac('sha256', $timestamp.'.'.$body, $secret);

        return $this->call('POST', route('stripe.webhook'), [], [], [], [
            'HTTP_STRIPE_SIGNATURE' => "t=$timestamp,v1=$signature", 'CONTENT_TYPE' => 'application/json',
        ], $body);
    };
    $this->refund = fn ($order, $cents) => ($this->event)([
        'object' => 'charge', 'amount' => $order->amount_cents, 'amount_refunded' => $cents,
        'id' => 'ch_test', 'payment_intent' => 'pi_'.$order->id, 'currency' => 'usd', 'livemode' => false,
        'metadata' => ['cbj_order' => $order->reference, 'upgrade' => $order->type->value],
    ], 'charge.refunded');
});

test('platform settings affect new orders while in-flight payments retain the original offer', function () {
    PlatformSetting::whereKey(1)->update(['options' => ['highlighted_cents' => 1250, 'highlighted_days' => 4]]);
    $order = ($this->start)();
    expect($order->amount_cents)->toBe(1250)->and($order->duration_days)->toBe(4);
    PlatformSetting::whereKey(1)->update(['options' => ['paid_upgrades' => false, 'highlighted_days' => 2, 'listing_days' => 15]]);
    ($this->event)(($this->session)($order))->assertNoContent();
    $promo = JobPromotion::sole();
    expect($promo->ends_at->eq($promo->starts_at->addDays(4)))->toBeTrue()
        ->and($this->job->refresh()->expires_at->eq($this->job->published_at->copy()->addDays(30)))->toBeTrue();
    $this->post(($this->checkout)('bump'))->assertSessionHasErrors('upgrade');
    $this->assertDatabaseCount('job_orders', 1);
});

test('only verified owners can start checkout for a visible listing with enough time', function () {
    $this->get(route('employer.listings.show', $this->job))->assertOk()->assertSee('Stripe test mode')
        ->assertSee('$9')->assertSee('$19')->assertSee('$5');
    $this->post(($this->checkout)('other'))->assertNotFound();
    foreach (['candidate', 'employer', 'admin'] as $role) {
        $this->actingAs(User::factory()->create()->assignRole($role))->post(($this->checkout)())->assertForbidden();
    }
    $this->actingAs($this->owner);
    $this->company->forceFill(['status' => 'suspended'])->save();
    $this->post(($this->checkout)())->assertForbidden();
    $this->company->forceFill(['status' => 'active'])->save();
    $this->job->forceFill(['expires_at' => now()->addDays(6)])->save();
    $this->post(($this->checkout)())->assertSessionHasErrors('upgrade');
    $this->job->forceFill(['status' => ListingStatus::Pending])->save();
    $this->post(($this->checkout)())->assertForbidden();
    $this->assertDatabaseCount('job_orders', 0);
});

test('orders use server prices, signed events and a single promotion for seven days', function (string $type, int $amount) {
    $order = ($this->start)($type);
    expect($order->listing_ends_at->eq($this->job->expires_at))->toBeTrue()
        ->and($order->listing_link_type)->toBe($this->job->link_type);
    expect($order->amount_cents)->toBe($amount)->and($order->currency)->toBe('USD')
        ->and($order->duration_days)->toBe(7)->and($order->paid_at)->toBeNull()->and($order->user_id)->toBe($this->owner->id);
    $session = ($this->session)($order);
    ($this->event)($session, 'checkout.session.completed', 'invalid')->assertStatus(400);
    $this->assertDatabaseMissing('platform_signals', ['name' => 'stripe:exception']);
    foreach (['amount_total' => 123, 'currency' => 'cad', 'id' => 'cs_wrong', 'client_reference_id' => 'wrong', 'livemode' => true] as $key => $value) {
        ($this->event)([$key => $value] + $session)->assertStatus(422);
    }
    $this->assertDatabaseHas('platform_signals', ['name' => 'stripe:exception', 'successful' => false]);
    ($this->event)(['payment_status' => 'unpaid'] + $session)->assertNoContent();
    $this->assertDatabaseCount('job_promotions', 0);
    ($this->event)($session)->assertNoContent();
    $this->travel(2)->hours();
    ($this->event)($session)->assertNoContent();
    $promo = JobPromotion::active(PromotionType::from($type))->sole();
    expect($promo->ends_at->eq($promo->starts_at->addDays(7)))->toBeTrue()
        ->and($promo->starts_at->eq(now()->subHours(2)))->toBeTrue();
    $this->get(route('dashboard'))->assertOk()->assertSee($order->type->label());
    $this->get(route('employer.orders.index'))->assertOk()->assertSee($order->amount());
    $this->get(route('employer.orders.show', $order->reference))->assertOk()->assertSee('Paid');
    $this->get(route('home'))->assertOk()->assertSee('Promoted')->assertSee($type === 'featured' ? 'Featured jobs' : 'job-row highlighted');
    $this->post(($this->checkout)($type))->assertSessionHasErrors('upgrade');
    expect($this->owner->inbox()->sole()->data['title'])->toBe('Upgrade payment receipt');
    $this->travelTo($promo->ends_at);
    $this->artisan('notifications:remind')->assertSuccessful();
    $this->artisan('notifications:remind')->assertSuccessful();
    expect($this->owner->inbox()->count())->toBe(2);
    expect(JobPromotion::active()->exists())->toBeFalse()->and(JobListing::visible()->count())->toBe(1);
})->with([['highlighted', 900], ['featured', 1900]]);

test('checkout can resume, return unpaid and cancel without granting placement', function () {
    $order = ($this->start)();
    $session = ['status' => 'open', 'payment_status' => 'unpaid', 'url' => 'https://checkout.stripe.com/test'] + ($this->session)($order);
    $this->gateway->shouldReceive('retrieve')->twice()->andReturn(Session::constructFrom($session));
    $this->gateway->shouldReceive('expire')->once()->andReturn(Session::constructFrom(['status' => 'expired'] + $session));
    ($this->start)();
    $this->post(($this->checkout)('featured'))->assertSessionHasErrors('upgrade');
    $this->assertDatabaseCount('job_orders', 1);
    $page = route('employer.orders.show', $order->reference);
    $this->get($page.'?paid=1')->assertOk()->assertSee('Resume checkout');
    $this->post(route('employer.orders.cancel', $order->reference))->assertRedirect($page);
    expect($order->refresh()->cancelled_at)->not->toBeNull();
    $this->assertDatabaseCount('job_promotions', 0);
    $this->actingAs(User::factory()->create()->assignRole('employer'));
    $this->get($page)->assertForbidden();
    $this->post(route('employer.orders.cancel', $order->reference))->assertForbidden();
    $this->get(route('admin.orders.index'))->assertForbidden();
});

test('a verified return can fulfill before the webhook, and refunds are monotonic', function () {
    $order = ($this->start)();
    $session = ($this->session)($order);
    $this->gateway->shouldReceive('retrieve')->once()->andReturn(Session::constructFrom($session));
    $this->get(route('employer.orders.show', $order->reference))->assertSee('Paid');
    ($this->event)($session)->assertNoContent();
    $this->assertDatabaseCount('job_promotions', 1);
    ($this->refund)($order, 200)->assertNoContent();
    expect(JobPromotion::active()->exists())->toBeTrue();
    ($this->refund)($order, 900)->assertNoContent();
    ($this->refund)($order, 100)->assertNoContent();
    ($this->event)($session)->assertNoContent();
    expect($this->owner->inbox()->count())->toBe(3);
    expect($order->refresh()->refunded_cents)->toBe(900)->and(JobPromotion::active()->exists())->toBeFalse();
});

test('a full refund delivered before completion never creates placement', function () {
    $order = ($this->start)();
    ($this->refund)($order, 900)->assertNoContent();
    ($this->event)(($this->session)($order))->assertNoContent();
    expect($order->refresh()->refunded_at)->not->toBeNull();
    $this->assertDatabaseCount('job_promotions', 0);
});

test('a bump changes only newest ranking, preserving the original date, expiry and search filters', function () {
    JobListing::factory()->for($this->company)->published()->create($this->remote + ['title' => 'Newer service role', 'published_at' => now()->subDay()]);
    $this->get(route('home'))->assertSeeInOrder(['Newer service role', $this->job->title]);
    $order = ($this->start)('bump');
    expect($order->amount_cents)->toBe(500);
    ($this->event)(($this->session)($order))->assertNoContent();
    $this->get(route('home'))->assertSeeInOrder([$this->job->title, 'Newer service role']);
    $this->get(route('home', ['posted' => '1']))->assertDontSee($this->job->title);
    $this->post(($this->checkout)('bump'))->assertSessionHasErrors('upgrade');
    $this->travel(1)->hour();
    JobListing::factory()->for($this->company)->published()->create($this->remote + ['title' => 'Most recent job']);
    $this->get(route('home'))->assertSeeInOrder(['Most recent job', $this->job->title, 'Newer service role']);
    $this->get(route('home', ['sort' => 'oldest']))->assertSeeInOrder([$this->job->title, 'Newer service role', 'Most recent job']);
    expect($this->job->fresh()->published_at->eq($this->job->published_at))->toBeTrue()
        ->and($this->job->fresh()->expires_at->eq($this->job->expires_at))->toBeTrue();
});

test('payment after closure is flagged for admins and a full refund resolves it', function () {
    $order = ($this->start)();
    $this->post(route('employer.listings.unpublish', $this->job))->assertRedirect();
    ($this->event)(($this->session)($order))->assertNoContent();
    expect($order->refresh()->review_reason)->not->toBeNull();
    $this->assertDatabaseCount('job_promotions', 0);
    $this->actingAs(User::factory()->create()->assignRole('admin'));
    $this->get(route('admin.dashboard'))->assertOk()->assertSee('Review 1 payment without placement');
    $page = route('admin.orders.index', ['review' => 1]);
    $this->get($page)->assertOk()->assertSee($order->review_reason);
    ($this->refund)($order, 900)->assertNoContent();
    $this->get($page)->assertSee('No matching orders');
});

test('closing an upgraded job permanently ends placement even when relisted', function () {
    $order = ($this->start)();
    ($this->event)(($this->session)($order))->assertNoContent();
    $this->post(route('employer.listings.unpublish', $this->job))->assertRedirect();
    $this->job->refresh()->forceFill(['status' => ListingStatus::Published])->save();
    expect($order->promotion->revoked_at)->not->toBeNull()->and(JobPromotion::active()->exists())->toBeFalse();
});

test('missing configuration and live keys in local development fail closed', function () {
    config(['promotions.webhook_secret' => '']);
    $this->post(($this->checkout)())->assertStatus(503);
    config(['promotions.webhook_secret' => 'whsec_test', 'promotions.stripe_secret' => 'sk_live_mock', 'promotions.allow_live' => true]);
    $this->post(($this->checkout)())->assertStatus(503);
    $this->assertDatabaseCount('job_orders', 0);
});

test('expired checkout events release the listing and retries cannot cancel a paid order', function () {
    $order = ($this->start)();
    $expired = ['status' => 'expired', 'payment_status' => 'unpaid'] + ($this->session)($order);
    ($this->event)($expired, 'checkout.session.expired')->assertNoContent();
    expect($order->refresh()->cancelled_at)->not->toBeNull();
    $new = ($this->start)('featured');
    ($this->event)(($this->session)($new))->assertNoContent();
    ($this->event)(['status' => 'expired'] + ($this->session)($new), 'checkout.session.expired')->assertNoContent();
    expect($new->refresh()->cancelled_at)->toBeNull()->and(JobPromotion::active()->count())->toBe(1);
});

test('an unverified owner cannot open checkout', function () {
    $this->owner->forceFill(['email_verified_at' => null])->save();
    $this->post(($this->checkout)())->assertRedirect(route('verification.notice'));
    $this->assertDatabaseCount('job_orders', 0);
});

test('late paid orders that need review notify staff and the paying employer once', function () {
    $admin = User::factory()->create()->assignRole('admin');
    $order = ($this->start)();
    $this->job->forceFill(['status' => ListingStatus::Archived])->save();
    ($this->event)(($this->session)($order))->assertNoContent();
    ($this->event)(($this->session)($order))->assertNoContent();
    expect($admin->inbox()->sole()->topic)->toBe('payments')
        ->and($this->owner->inbox()->sole()->data['title'])->toBe('Payment received for review');
});
