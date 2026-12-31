<?php

use App\Actions\BulkListings;
use App\Enums\ListingStatus;
use App\Enums\NoticeTopic;
use App\Jobs\CheckListingLink;
use App\Models\Employer;
use App\Models\EmployerFeed;
use App\Models\JobListing;
use App\Models\PlatformSetting;
use App\Models\State;
use App\Models\User;
use App\Models\ZipCode;
use App\Notifications\PortalNotice;
use App\Services\ApplicationLinkCheck;
use App\Services\Feeds\FeedAddress;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    $this->freezeSecond();
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    State::insert(['code' => 'CA', 'name' => 'California']);
    ZipCode::insert(['code' => '92555', 'state_code' => 'CA', 'city' => 'Moreno Valley', 'aliases' => '[]']);
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->company = Employer::factory()->for($this->owner)->active()->create();
    $this->actingAs($this->owner);
    $this->jobs = JobListing::factory()->for($this->company);
    $this->action = route('employer.listings.maintain');
    config(['cache.default' => 'array']);
    Queue::fake();
    Http::preventStrayRequests();
    app()->instance(FeedAddress::class, new class extends FeedAddress
    {
        protected function resolve(string $host): array
        {
            return [$host === 'unsafe.example.com' ? '127.0.0.1' : '1.1.1.1'];
        }
    });
});

function maintenanceSelection(string $operation, JobListing ...$jobs): array
{
    return [
        'operation' => $operation, 'picked' => collect($jobs)->pluck('id')->all(),
        'versions' => collect($jobs)->mapWithKeys(fn ($job) => [$job->id => BulkListings::version($job->fresh())])->all(),
    ];
}

test('health filters and actions are scoped to owned jobs and require a current selection', function () {
    $other = JobListing::factory()->published()->create(['title' => 'Private role elsewhere']);
    $a = $this->jobs->published()->create(['title' => 'Parts Manager', 'published_at' => now()->subDays(24)]);
    $b = $this->jobs->published()->create(['title' => 'Mechanic']);
    $this->get(route('employer.listings.health', ['filter' => 'stale']))->assertOk()
        ->assertSee('Parts Manager')->assertDontSee('Mechanic')->assertDontSee($other->title);
    $this->get(route('employer.listings.health', ['filter' => 'draft']))->assertOk()->assertDontSee('Parts Manager');
    $this->post($this->action, maintenanceSelection('close', $a, $other))->assertNotFound();
    $old = maintenanceSelection('close', $a, $b);
    $b->update(['title' => 'New title']);
    $this->post($this->action, $old)->assertSessionHasErrors('picked');
    expect($a->fresh()->auto_renew)->toBeFalse()->and($a->fresh()->status)->toBe(ListingStatus::Published);
    $this->actingAs(User::factory()->create()->assignRole('candidate'))
        ->get(route('employer.listings.health'))->assertForbidden();
});

test('bulk draft submission is atomic and supports withdrawal, renewal and closure', function () {
    $a = $this->jobs->create();
    $b = $this->jobs->create(['apply_url' => 'https://localhost/jobs']);
    $this->post($this->action, maintenanceSelection('submit', $a, $b))->assertSessionHasErrors('apply_url');
    expect($a->fresh()->status)->toBe(ListingStatus::Draft);
    $b->update(['apply_url' => 'https://example.com/jobs']);
    $this->post($this->action, maintenanceSelection('submit', $a, $b))->assertSessionHas('notice');
    expect($a->fresh()->status)->toBe(ListingStatus::Pending);
    $this->post($this->action, maintenanceSelection('withdraw', $a, $b))->assertSessionHas('notice');
    expect($b->fresh()->status)->toBe(ListingStatus::Draft);
    $live = $this->jobs->published()->create();
    $this->post($this->action, maintenanceSelection('enable', $live))->assertSessionHas('notice');
    $this->post($this->action, maintenanceSelection('close', $live))->assertSessionHas('notice');
    expect($live->fresh()->auto_renew)->toBeFalse()->and($live->fresh()->status)->toBe(ListingStatus::Archived);
    $expired = $this->jobs->published()->create(['published_at' => now()->subDays(31)]);
    $this->post($this->action, maintenanceSelection('renew', $expired))->assertSessionHas('notice');
    expect($expired->fresh()->status)->toBe(ListingStatus::Pending);
});

test('an opted in Quick Apply listing renews through review once without moving the confirmation date', function () {
    $job = $this->jobs->published()->create(['link_type' => 'onsite']);
    $this->post($this->action, maintenanceSelection('enable', $job))->assertSessionHas('notice');
    auth()->logout();
    $this->travel(30)->days();
    $this->artisan('listings:maintain --dry-run')->assertSuccessful();
    expect($job->fresh()->effectiveStatus())->toBe(ListingStatus::Expired);
    $this->artisan('listings:maintain')->assertSuccessful();
    $this->artisan('listings:maintain')->assertSuccessful();
    expect($job->refresh()->status)->toBe(ListingStatus::Pending)
        ->and($job->confirmed_open_at->equalTo(now()->subDays(30)))->toBeTrue()
        ->and($job->auto_renew)->toBeTrue()->and($job->expires_at)->toBeNull();
    $this->assertDatabaseHas('expired_listing_terms', ['listing_id' => $job->id]);
    $this->actingAs($this->owner)->post($this->action, maintenanceSelection('disable', $job))->assertSessionHas('notice');
    expect($job->fresh()->auto_renew)->toBeFalse();
    Queue::assertNotPushed(CheckListingLink::class);
});

test('renewal without review respects the configured free term and requires fresh confirmation and link evidence', function () {
    PlatformSetting::findOrFail(1)->forceFill(['options' => ['review_renewals' => false, 'listing_days' => 45]])->save();
    $due = $this->jobs->published()->state(['published_at' => now()->subDays(45), 'expires_at' => now(), 'auto_renew' => true, 'confirmed_open_at' => now()->subDays(30)]);
    $ok = $due->create();
    $old = $due->create(['confirmed_open_at' => now()->subDays(60), 'link_type' => 'onsite']);
    $unknown = $due->create();
    $off = $due->create(['auto_renew' => false]);
    $ok->forceFill(['link_health' => 'healthy', 'link_checked_at' => now()->subHour()])->save();
    $this->artisan('listings:maintain')->assertSuccessful();
    expect($ok->refresh()->expires_at->equalTo(now()->addDays(45)))->toBeTrue()
        ->and($ok->orders()->count())->toBe(0)
        ->and($off->fresh()->effectiveStatus())->toBe(ListingStatus::Expired);
    foreach ([$unknown, $old] as $blocked) {
        expect($blocked->refresh()->auto_renew)->toBeFalse()->and($blocked->effectiveStatus())->toBe(ListingStatus::Expired);
    }
    expect($this->owner->notifications()->where('data->context->maintenance', 'blocked')->count())->toBe(2);
});

test('stale notices are sent once and disappear from delivery after a confirmation', function () {
    $job = $this->jobs->published()->create(['published_at' => now()->subDays(21)]);
    $this->artisan('listings:maintain')->assertSuccessful();
    $this->artisan('listings:maintain')->assertSuccessful();
    $notice = new PortalNotice(NoticeTopic::Expiration, $this->owner->notifications()->sole()->data);
    expect($notice->isActionable($this->owner, true))->toBeTrue();
    $this->post($this->action, maintenanceSelection('confirm', $job))->assertSessionHas('notice');
    expect($notice->isActionable($this->owner, true))->toBeFalse()
        ->and($job->fresh()->stale_reminded_at)->toBeNull()
        ->and($job->fresh()->expires_at->equalTo($job->expires_at))->toBeTrue();
});

test('only live external destinations are queued and feed positions stay source managed', function () {
    $sample = $this->jobs->published()->create(['apply_url' => 'https://carbizjobs.invalid/demo']);
    $this->jobs->published()->create(['link_type' => 'onsite']);
    $this->jobs->create();
    $feed = EmployerFeed::forceCreate(['employer_id' => $this->company->id, 'format' => 'json', 'url' => 'https://feeds.example.com/jobs.json', 'application_host' => 'careers.example.com']);
    $job = $this->jobs->published()->create(['employer_feed_id' => $feed->id, 'feed_job_id' => 'job-1', 'feed_deadline' => now()->addDays(5)]);
    $this->artisan('listings:maintain --dry-run')->assertSuccessful();
    Queue::assertNotPushed(CheckListingLink::class);
    $this->artisan('listings:maintain')->assertSuccessful();
    Queue::assertPushed(CheckListingLink::class, 1);
    Queue::assertPushed(CheckListingLink::class, fn ($check) => $check->listingId === $job->id);
    foreach ([$sample, $job] as $excluded) {
        $this->post($this->action, maintenanceSelection('enable', $excluded))->assertForbidden();
    }
});

test('broken link checks alert once per incident and clear after recovery or editing', function () {
    $job = $this->jobs->published()->create();
    $this->post($this->action, maintenanceSelection('check', $job))->assertSessionHas('notice');
    Queue::assertPushed(CheckListingLink::class);
    Http::fakeSequence()->push('', 404)->push('', 410)->push('', 302, ['Location' => '/now-hiring'])->push('', 200);
    $check = new CheckListingLink($job->id);
    $this->travel(1)->hour();
    $check->handle(app(ApplicationLinkCheck::class));
    $check->handle(app(ApplicationLinkCheck::class));
    expect($job->fresh()->link_health)->toBe('broken')->and($job->fresh()->updated_at->equalTo($job->updated_at))->toBeTrue();
    $notice = new PortalNotice(NoticeTopic::Expiration, $this->owner->notifications()->sole()->data);
    expect($notice->isActionable($this->owner, true))->toBeTrue();
    $this->get(route('employer.listings.health', ['filter' => 'broken']))->assertOk()->assertSee('Broken link')->assertSee('410');
    $check->handle(app(ApplicationLinkCheck::class));
    expect($notice->isActionable($this->owner, true))->toBeFalse()->and($job->fresh()->link_health)->toBe('healthy');
    $job->refresh()->update(['apply_url' => 'https://example.com/new']);
    expect($job->fresh()->link_checked_at)->toBeNull();
    Http::assertSentCount(4);
});

test('unsafe redirects and blocked checks never mark a link broken', function () {
    Http::fakeSequence()->push('', 302, ['Location' => 'https://unsafe.example.com/'])->push('', 403)->push('', 503);
    $checker = app(ApplicationLinkCheck::class);
    foreach ([null, 403, 503] as $status) {
        expect($checker->inspect('https://example.com/job'))->toBe(['unverified', $status]);
    }
    Http::assertSentCount(3);
    Http::assertNotSent(fn ($request) => $request->method() !== 'HEAD' || str_contains($request->url(), 'unsafe'));
});

test('a posting pause stops renewals and sends just one expiration notice', function () {
    PlatformSetting::findOrFail(1)->forceFill(['options' => ['posting' => false]])->save();
    $job = $this->jobs->published()->create([
        'auto_renew' => true, 'link_type' => 'onsite', 'published_at' => now()->subDays(30), 'confirmed_open_at' => now()->subWeek(),
    ]);
    $this->artisan('listings:maintain')->assertSuccessful();
    $this->artisan('notifications:remind')->assertSuccessful();
    expect($job->refresh()->auto_renew)->toBeFalse()->and($job->effectiveStatus())->toBe(ListingStatus::Expired)
        ->and($this->owner->notifications()->sole()->data['title'])->toBe('Automatic renewal stopped');
});

test('a check cannot update a listing whose destination changed during the request', function () {
    $job = $this->jobs->published()->create();
    Http::fake(function () use ($job) {
        $job->update(['apply_url' => 'https://example.com/new']);

        return Http::response('', 410);
    });
    (new CheckListingLink($job->id))->handle(app(ApplicationLinkCheck::class));
    expect($job->fresh()->link_health)->toBeNull()->and($this->owner->notifications()->count())->toBe(0);
});

test('feed maintenance notices resolve their own feed and the pending review queue', function () {
    $feed = EmployerFeed::forceCreate(['employer_id' => $this->company->id, 'format' => 'json', 'url' => 'https://feeds.example.com/jobs.json', 'application_host' => 'careers.example.com']);
    $notice = new PortalNotice(NoticeTopic::Listings, ['route' => 'employer.feeds.show', 'parameters' => [$feed->id]]);
    $review = new PortalNotice(NoticeTopic::JobQueue, ['route' => 'admin.listings.index', 'parameters' => ['status' => 'pending']]);
    $admin = User::factory()->create()->assignRole('admin');
    expect($notice->isActionable($this->owner, true))->toBeTrue()
        ->and($notice->isActionable(User::factory()->create()->assignRole('employer'), true))->toBeFalse()
        ->and($review->isActionable($admin, true))->toBeFalse();
    $this->jobs->create(['status' => ListingStatus::Pending, 'employer_feed_id' => $feed->id, 'feed_job_id' => 'job-2', 'feed_deadline' => now()->addDays(5)]);
    expect($review->isActionable($admin, true))->toBeTrue();
});

test('automatic renewal leaves a replacement job alone and does not repost the original', function () {
    $job = $this->jobs->published()->create([
        'auto_renew' => true, 'link_type' => 'onsite', 'published_at' => now()->subDays(30), 'confirmed_open_at' => now()->subWeek(),
    ]);
    $replacement = $this->jobs->published()->create();
    $this->artisan('listings:maintain')->assertSuccessful();
    expect($job->refresh()->effectiveStatus())->toBe(ListingStatus::Expired)
        ->and($job->auto_renew)->toBeFalse()
        ->and($replacement->fresh()->effectiveStatus())->toBe(ListingStatus::Published)
        ->and($this->owner->notifications()->sole()->data['message'])->toContain('Another listing');
});
