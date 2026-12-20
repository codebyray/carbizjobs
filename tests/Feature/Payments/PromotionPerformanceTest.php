<?php

use App\Enums\ListingStatus;
use App\Enums\PromotionType;
use App\Models\Employer;
use App\Models\JobListing;
use App\Models\JobOrder;
use App\Models\JobPromotion;
use App\Models\User;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->travelTo('2026-12-20 14:00:00');
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->company = Employer::factory()->active()->for($this->owner)->create();
    $this->job = JobListing::factory()->published()->for($this->company)->create([
        'workplace' => 'remote', 'state_code' => null, 'zip_code' => null, 'city' => null,
        'published_at' => now()->subDays(24),
    ]);
    $this->actingAs($this->owner);
    $this->purchase = function (PromotionType $type, int $daysAgo) {
        $start = now()->subDays($daysAgo);
        $order = JobOrder::forceCreate([
            'job_listing_id' => $this->job->id, 'user_id' => $this->owner->id,
            'reference' => (string) Str::uuid(), 'type' => $type,
            'amount_cents' => $type->cents(), 'duration_days' => $type->days(),
            'listing_published_at' => $this->job->published_at, 'listing_ends_at' => $this->job->expires_at,
            'listing_link_type' => $this->job->link_type, 'paid_at' => $start, 'created_at' => $start,
        ]);
        JobPromotion::forceCreate([
            'job_order_id' => $order->id, 'starts_at' => $start,
            'ends_at' => $type->days() ? $start->copy()->addDays($type->days()) : $this->job->expires_at,
        ]);

        return $order;
    };
    $this->activity = function (string $event, $when, ?string $visitor = null, ?int $job = null) {
        DB::table('listing_events')->insert([
            'job_listing_id' => $job ?? $this->job->id, 'event' => $event, 'created_at' => $when,
            'source' => 'search', 'visitor_id' => $visitor ?? (string) Str::uuid(),
        ]);
    };
    $this->page = fn ($order) => route('employer.orders.show', $order->reference);
    $this->reports = route('employer.orders.index', ['reports' => 1]);
});

test('upgrade periods split boundary events, count distinct viewers and use the price actually paid', function () {
    $order = ($this->purchase)(PromotionType::Highlighted, 15);
    $order->forceFill(['amount_cents' => 1234])->save();
    $start = $order->paid_at->toImmutable();
    foreach ([-7, 0, 1, 7, 14] as $offset) {
        ($this->activity)('click', $start->addDays($offset));
    }
    ($this->activity)('click', $start, null, JobListing::factory()->create(['workplace' => 'remote', 'state_code' => null, 'zip_code' => null, 'city' => null])->id);
    $visitor = (string) Str::uuid();
    ($this->activity)('view', $start, $visitor);
    ($this->activity)('view', $start->addDay(), $visitor);
    ($this->activity)('impression', $start->subSecond());
    ($this->activity)('save', $start);
    $response = $this->get(($this->page)($order))->assertOk()->assertSee('Upgrade performance')
        ->assertSee('Application link clicks')->assertSee('$6.17')->assertSee('Before')->assertSee('After')
        ->assertDontSee($visitor);
    $report = $response->viewData('report');
    expect($report['change'])->toBe(['impressions' => -1, 'viewers' => 1, 'saves' => 1, 'clicks' => 1])
        ->and($report['windows']['before']['counts']->clicks)->toBe(1)
        ->and($report['windows']['during']['counts']->clicks)->toBe(2)
        ->and($report['windows']['after']['counts']->clicks)->toBe(1);
});

test('a running upgrade compares elapsed time only and never invents a cost with zero clicks', function () {
    $order = ($this->purchase)(PromotionType::Featured, 2);
    ($this->activity)('click', now()->subDays(5));
    ($this->activity)('click', now()->addHour());
    $report = $this->get(($this->page)($order))->assertOk()->assertSee('In progress')->viewData('report');
    expect($report['windows']['before']['counts']->clicks)->toBe(0)
        ->and($report['windows']['after']['counts'])->toBeNull()
        ->and($report['costPerClick'])->toBeNull();

    $order->forceFill(['listing_published_at' => now()->subDays(3)])->save();
    $this->get(($this->page)($order))->assertSee('equal-length comparison')
        ->assertViewHas('report', fn ($report) => $report['change'] === null);
});

test('a bump measures just 24 hours and partial refunds reduce the cost of details clicks', function () {
    $this->job->update(['link_type' => 'details']);
    $order = ($this->purchase)(PromotionType::Bump, 3);
    $order->forceFill(['amount_cents' => 500, 'refunded_cents' => 125])->save();
    ($this->purchase)(PromotionType::Highlighted, 6);
    ($this->activity)('click', now()->subDays(3));
    ($this->activity)('click', now()->subDays(2));
    $report = $this->get(($this->page)($order))->assertOk()->assertSee('First 24 hours')
        ->assertSee('Job details link clicks')->assertSee('Another upgrade overlapped')->assertSee('$3.75')->viewData('report');
    expect($report['windows']['during']['counts']->clicks)->toBe(1)
        ->and($report['windows']['after']['counts']->clicks)->toBe(1)
        ->and($report['costPerClick'])->toEqual(375);
});

test('full refunds stop measurement at revocation and keep the original comparison separate from renewals', function () {
    $order = ($this->purchase)(PromotionType::Highlighted, 4);
    $order->forceFill(['refunded_at' => now()->subDays(2), 'refunded_cents' => $order->amount_cents])->save();
    $order->promotion->forceFill(['revoked_at' => now()->subDays(2)])->save();
    ($this->activity)('click', now()->subDays(3));
    ($this->activity)('click', now()->subDays(2));
    $this->travelTo('2026-12-19 14:00:00');
    $this->job->forceFill(['status' => ListingStatus::Archived])->save();
    $this->job->forceFill(['status' => ListingStatus::Published, 'published_at' => now(), 'link_type' => 'details'])->save();
    ($this->activity)('click', now()->addHour());
    $this->travel(1)->day();
    $report = $this->get(($this->page)($order))->assertOk()->assertSee('Application link clicks')->viewData('report');
    expect($report['net'])->toBe(0)->and($report['costPerClick'])->toBeNull()
        ->and($report['windows']['during']['counts']->clicks)->toBe(1)
        ->and($report['windows']['after']['counts']->clicks)->toBe(1);
});

test('closing a listing during placement stops all later activity from entering the report', function () {
    $order = ($this->purchase)(PromotionType::Featured, 2);
    ($this->activity)('click', now()->subSecond());
    $this->job->forceFill(['status' => ListingStatus::Archived])->save();
    $this->travel(1)->day();
    ($this->activity)('click', now()->subHour());
    $report = $this->get(($this->page)($order))->assertOk()->viewData('report');
    expect($report['running'])->toBeFalse()
        ->and($report['windows']['during']['counts']->clicks)->toBe(1)
        ->and($report['windows']['after']['counts'])->toBeNull();
});

test('older orders use matching publication details and flag incomplete imported events', function () {
    $order = ($this->purchase)(PromotionType::Highlighted, 10);
    $order->forceFill(['listing_link_type' => null, 'listing_ends_at' => null])->save();
    ($this->activity)('view', now()->subDays(12));
    DB::table('listing_events')->update(['source' => 'legacy']);
    ($this->activity)('click', now()->subDay());
    $report = $this->get(($this->page)($order))->assertOk()->assertSee('Application link clicks')
        ->assertSee('Some counts may be incomplete')->viewData('report');
    expect($report['windows']['after']['counts']->clicks)->toBe(1)->and($report['change'])->toBeNull();

    $this->job->forceFill(['published_at' => now()->subDays(2), 'link_type' => 'details'])->save();
    $this->get(($this->page)($order))->assertOk()->assertSee('Outbound link clicks')
        ->assertViewHas('report', fn ($report) => $report['windows']['after']['counts'] === null);
});

test('expired event history is distinct from observed zero activity', function () {
    $order = ($this->purchase)(PromotionType::Highlighted, 15);
    $this->travel(181)->days();
    $this->get(($this->page)($order))->assertOk()->assertSee('outside the 180-day reporting history')
        ->assertDontSee('Change from the preceding period')
        ->assertViewHas('report', fn ($report) => $report['costPerClick'] === null && ! $report['windows']['during']['counts']);
});

test('report history filters owned purchases and excludes unapplied or inaccessible jobs', function () {
    $order = ($this->purchase)(PromotionType::Featured, 8);
    $page = ($this->page)($order);
    $empty = Employer::factory()->active()->for($this->owner)->create();
    $foreign = JobListing::factory()->create(['workplace' => 'remote', 'state_code' => null, 'zip_code' => null, 'city' => null]);
    $this->get($this->reports.'&listing='.$this->job->id)->assertOk()->assertSee($page.'#performance');
    $this->get($this->reports.'&company='.$empty->id)->assertOk()->assertDontSee($page);
    $this->get($this->reports.'&listing='.$foreign->id)->assertNotFound();
    $this->get($this->reports.'&company='.$foreign->employer_id)->assertNotFound();
    $this->get(route('employer.analytics', ['listing' => $this->job->id]))->assertOk()->assertSee('Upgrade reports');
    $other = User::factory()->create()->assignRole('employer');
    $this->actingAs($other)->get($page)->assertForbidden();
    $this->get($this->reports)->assertOk()->assertDontSee($page);
    $this->actingAs($this->owner);
    $order->promotion()->delete();
    $order->forceFill(['review_reason' => 'Listing closed'])->save();
    $this->get($page)->assertOk()->assertDontSee('Upgrade performance');
    $this->get($this->reports)->assertOk()->assertDontSee($page);
    $this->get(route('employer.orders.index'))->assertOk()->assertSee($page);
});

test('losing listing access keeps receipts private and removes the performance data', function () {
    $order = ($this->purchase)(PromotionType::Bump, 1);
    $this->owner->roles()->first()->revokePermissionTo('jobs.own.view');
    $this->actingAs($this->owner->fresh())->get($this->reports)->assertForbidden();
    $this->get(($this->page)($order))->assertOk()->assertDontSee('Upgrade performance');
});
