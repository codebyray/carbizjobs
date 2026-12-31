<?php

use App\Actions\SyncJobFeed;
use App\Livewire\JobBoard;
use App\Models\AdminAuditEvent;
use App\Models\ExternalJob;
use App\Models\JobSource;
use App\Models\ProviderMonth;
use App\Models\State;
use App\Models\User;
use App\Models\ZipCode;
use App\Services\Feeds\FeedClient;
use App\Services\Feeds\FeedException;
use App\Services\Feeds\JobsApiClient;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo('2026-12-15 13:10:00');
    $this->seed([JobTaxonomySeeder::class, RolesAndPermissionsSeeder::class]);
    State::insert([['code' => 'CA', 'name' => 'California'], ['code' => 'CO', 'name' => 'Colorado']]);
    ZipCode::insert(['code' => '80202', 'state_code' => 'CO', 'city' => 'Denver', 'aliases' => '[]']);
    Http::preventStrayRequests();
    config(['job-feeds.thejobsapi.token' => 'test-secret-key']);
    $this->record = [
        'id' => 4100, 'title' => 'Automotive Service Advisor', 'organization' => 'Rocky Mountain Motors', 'country' => 'US',
        'source_domain' => 'jobs.example.com', 'url' => 'https://jobs.example.com/4100', 'apply_url' => 'https://apply.example.com/start',
        'date_posted' => '2026-12-14T17:30:00.000Z', 'date_created' => '2026-12-15T08:00:00Z',
        'date_valid_through' => '2027-01-01T00:00:00Z', 'employment_type' => ['FULL_TIME'],
        'description_text' => '<b>Maintain vehicles</b>',
        'locations' => [['address' => ['addressLocality' => 'Denver', 'addressRegion' => 'CO', 'addressCountry' => 'US', 'postalCode' => '80202']]],
        'salary' => ['currency' => 'USD', 'value' => ['minValue' => 22.75, 'maxValue' => 32, 'unitText' => 'HOUR']],
    ];
    $this->sync = fn (bool $preview = false) => app(SyncJobFeed::class)->run('thejobsapi', enable: ! $preview, preview: $preview);
    $this->admin = fn () => $this->actingAs(User::factory()->create()->assignRole('admin'));
    $this->settings = [
        'priority' => 70, 'batch_limit' => 50, 'monthly_records' => 1200, 'monthly_requests' => 200,
        'include' => "automotive service advisor\nautomotive technician", 'lifetime_days' => 14,
        'exclude' => 'diesel', 'employers' => 'Bad Motors', 'mapping' => 'advisor = warranty',
    ];
    $this->partner = ['name' => 'Metro Auto', 'driver' => 'xml', 'url' => 'https://feed.example.com/open', 'hosts' => ['jobs.example.com']];
    $this->xml = '<jobs complete="true" count="1"><job><id>105</id><industry>automotive</industry><country>US</country><title>Automotive Service Advisor</title><company>Rocky Mountain Motors</company><category>service-advisor</category><employment_type>full-time</employment_type><city>Denver</city><state>CO</state><url>https://jobs.example.com/105</url><published_at>2026-12-14T10:00:00Z</published_at><expires_at>2027-01-10T10:00:00Z</expires_at></job></jobs>';
});

test('The Jobs API stays disabled until explicitly configured and activated', function () {
    config(['job-feeds.thejobsapi.token' => null]);
    ($this->admin)();
    $this->get(route('admin.feeds.index'))->assertOk()->assertSee('API key needed');
    $this->post(route('admin.feeds.update', 'thejobsapi'), ['action' => 'enable'])->assertSessionHasErrors('feed');
    $this->artisan('jobs:sync thejobsapi --preview')->assertFailed();
    $this->artisan('jobs:sync')->assertSuccessful();
    Http::assertNothingSent();
    $this->assertDatabaseCount('job_sources', 0);
});

test('scheduled imports skip manual providers without spending credits or disabling manual sync', function () {
    config(['job-feeds.thejobsapi.scheduled' => false]);
    $source = JobSource::provider('thejobsapi');
    $source->forceFill(['is_enabled' => true, 'last_synced_at' => now()->subDay()])->save();
    $this->artisan('jobs:sync --scheduled')->expectsOutputToContain('manual sync only')->assertSuccessful();
    Http::assertNothingSent();
    $this->assertDatabaseCount('job_import_runs', 0);
    expect($source->fresh()->is_enabled)->toBeTrue();
    ($this->admin)();
    $this->get(route('admin.feeds.index'))->assertOk()->assertSee('Manual sync only');
    $this->get(route('admin.analytics.health'))->assertOk()->assertSee('Manual sync only');
    // Existing imports check expired IDs before requesting new openings.
    Http::fakeSequence()->push([])->push([$this->record]);
    $this->artisan('jobs:sync thejobsapi')->assertSuccessful();
    $this->assertDatabaseCount('external_jobs', 1);
});

test('preview uses credits without storing job data and shows a sanitized sample', function () {
    Http::fakeSequence()->push([$this->record], 200, ['x-jobs-remaining' => '9999', 'x-requests-remaining' => '4999', 'x-period-end' => '2027-01-15T00:00:00Z']);
    ($this->admin)();
    $this->post(route('admin.feeds.update', 'thejobsapi'), ['action' => 'preview'])->assertRedirect(route('admin.feeds.index'));
    $this->get(route('admin.feeds.index'))->assertOk()->assertSee('Rocky Mountain Motors')->assertDontSee('test-secret-key');
    $this->get(route('admin.feeds.show', 'thejobsapi'))->assertOk()->assertSee('9,999')->assertDontSee('test-secret-key');
    $this->assertDatabaseCount('external_jobs', 0);
    $this->assertDatabaseCount('job_sources', 0);
    $this->assertDatabaseCount('job_import_runs', 0);
    expect(ProviderMonth::sole()->records)->toBe(1);
    Http::assertSent(fn (Request $r) => $r->hasHeader('Authorization', 'Bearer test-secret-key')
        && str_starts_with($r->url(), 'https://api.thejobsapi.com/v1/active-ats?country=US')
        && str_contains($r->url(), 'limit=10') && ! str_contains($r->url(), 'test-secret-key'));
});

test('filtered incremental sync normalizes original links and pay and preserves untouched jobs', function () {
    $second = ['id' => 4101, 'title' => 'Automotive Sales Consultant', 'date_valid_through' => null, 'work_arrangement' => 'remote'] + $this->record;
    Http::fakeSequence()->push([$this->record, $second, ['id' => 4102, 'country' => 'CA'] + $this->record,
        ['id' => 4103, 'title' => 'Hospital Manager'] + $this->record, ['id' => 4104, 'url' => 'https://fake.example.org/'] + $this->record,
        ['id' => 4105, 'date_valid_through' => '2026-12-15T09:00:00Z'] + $this->record])
        ->push([])->push([['organization' => 'New Motors'] + $this->record])
        ->push([4101, 9999])->push([])->push([]);
    $run = ($this->sync)();
    expect($run->imported)->toBe(2)->and($run->skipped)->toBe(4);
    $job = ExternalJob::whereExternalId('4100')->sole();
    expect($job->company_name)->toBe('Rocky Mountain Motors')->and($job->category->slug)->toBe('service-advisor')
        ->and($job->zip_code)->toBe('80202')->and($job->pay_min_cents)->toBe(2275)->and($job->pay_max_cents)->toBe(3200)
        ->and($job->summary)->toBe('Maintain vehicles')->and($job->apply_url)->toBe($this->record['url'])
        ->and($job->expires_at->toDateString())->toBe('2027-01-01');
    expect(ExternalJob::whereExternalId('4101')->sole()->eligible_states)->toBe(['CO']);
    $this->get(route('jobs.index'))->assertSee('via The Jobs API')->assertSee('$22.75');
    $this->get(route('jobs.out', ['partner', $job->id]))->assertRedirect($this->record['url']);
    expect(ProviderMonth::sole()->clicks)->toBe(1);
    ($this->sync)();
    Http::assertSentCount(1);
    $this->travel(6)->hours();
    ($this->sync)();
    expect(ExternalJob::visible()->count())->toBe(2)->and($job->refresh()->company_name)->toBe('New Motors');
    $this->travel(6)->hours();
    expect(($this->sync)()->removed)->toBe(1)->and(ExternalJob::visible()->sole()->id)->toBe($job->id);
    Http::assertSent(fn (Request $r) => str_contains($r->url(), '/modified-ats?') && str_contains($r->url(), 'date_modified_gte='));
    Http::assertSent(fn (Request $r) => str_contains($r->url(), '/expired-ats?country=US&time_frame=1d'));
    expect(ProviderMonth::sole()->records)->toBe(7);
});

test('bounded imports resume cursors and never advance on a failed response or exceed the local budget', function () {
    JobSource::provider('thejobsapi')->forceFill(['settings' => ['batch_limit' => 1, 'monthly_records' => 2]])->save();
    Http::fakeSequence()->push([$this->record])->push('test-secret-key', 429)
        ->push([['id' => 4200, 'title' => 'Auto Body Technician'] + $this->record]);
    ($this->sync)();
    $state = JobSource::sole()->sync_state;
    expect($state['cursor'])->toBe(4100);
    expect(fn () => ($this->sync)())->toThrow(FeedException::class, 'usage limit');
    expect(JobSource::sole()->sync_state)->toEqual($state)->and(JobSource::sole()->importRuns()->latest('id')->first()->error)->not->toContain('test-secret-key');
    ($this->sync)();
    Http::assertSent(fn (Request $r) => str_contains($r->url(), 'cursor=4100'));
    expect(fn () => ($this->sync)())->toThrow(FeedException::class, 'Record budget');
    Http::assertSentCount(3);
    expect(ExternalJob::visible()->count())->toBe(2)->and(ProviderMonth::sole()->records)->toBe(2);
});

test('admin rules limit eligibility, override category and preserve a manual hide across updates', function () {
    ($this->admin)();
    $save = route('admin.feeds.settings', 'thejobsapi');
    $this->put($save, ['mapping' => 'advisor = nonexistent'] + $this->settings)->assertSessionHasErrors('mapping');
    $this->put($save, ['include' => ''] + $this->settings)->assertSessionHasErrors('include');
    $this->put($save, $this->settings)->assertSessionHasNoErrors();
    Http::fakeSequence()->push([$this->record, ['id' => 4101, 'title' => 'Automotive Technician Diesel'] + $this->record, ['id' => 4102, 'organization' => 'Bad Motors LLC'] + $this->record])
        ->push([])->push([$this->record]);
    ($this->sync)();
    $job = ExternalJob::visible()->sole();
    expect($job->category->slug)->toBe('warranty')->and($job->expires_at->toDateString())->toBe('2026-12-28');
    $visibility = route('admin.feeds.visibility', ['thejobsapi', $job->id]);
    $this->put(route('admin.feeds.visibility', ['usajobs', $job->id]), ['hidden' => 1])->assertNotFound();
    $this->put($visibility, ['hidden' => 1])->assertRedirect();
    $this->travel(6)->hours();
    ($this->sync)();
    $this->get(route('jobs.out', ['partner', $job->id]))->assertNotFound();
    $this->get(route('admin.feeds.show', ['thejobsapi', 'hidden' => 1]))->assertOk()->assertSee('Restore');
    $this->put($visibility, ['hidden' => 0])->assertRedirect();
    $hidden = AdminAuditEvent::whereAction('listing-hide')->sole();
    expect($hidden->change_set['Hidden'])->toBe([false, true])
        ->and(AdminAuditEvent::whereAction('listing-restore')->sole()->change_set['Hidden'])->toBe([true, false]);
    expect(ExternalJob::visible()->count())->toBe(1);
    $this->put($save, ['employers' => 'Rocky Mountain Motors'] + $this->settings)->assertSessionHasNoErrors();
    expect(ExternalJob::visible()->count())->toBe(0);
});

test('monthly revenue is statement based and provider controls are restricted to administrators', function () {
    $path = route('admin.feeds.revenue', 'thejobsapi');
    $this->actingAs(User::factory()->create()->assignRole('employer'));
    $this->put($path)->assertForbidden();
    $this->get(route('admin.feeds.show', 'thejobsapi'))->assertForbidden();
    $this->put(route('admin.feeds.settings', 'thejobsapi'))->assertForbidden();
    ($this->admin)();
    $this->put($path, ['month' => '2026-12', 'revenue' => '12.52'])->assertSessionHasNoErrors();
    $this->put($path, ['month' => '2026-12', 'revenue' => '14.10'])->assertSessionHasNoErrors();
    expect(ProviderMonth::sole()->revenue_cents)->toBe(1410);
    $this->get(route('admin.feeds.show', 'thejobsapi'))->assertOk()->assertSee('$14.10');
});

test('XML snapshots respect provider priority, reject DTDs and never partially replace the inventory', function () {
    config(['job-feeds.metro' => ['affiliate' => true] + $this->partner]);
    Http::fakeSequence()->push([$this->record])->push($this->xml)->push('<!DOCTYPE jobs>'.$this->xml)->push('<jobs complete="true" count="1"/>');
    ($this->sync)();
    $sync = fn () => app(SyncJobFeed::class)->run('metro', enable: true);
    $sync();
    expect(ExternalJob::visible()->sole()->source->slug)->toBe('metro');
    $this->get(route('jobs.index'))->assertOk()->assertSee('Sponsored')->assertSee('referral fee');
    expect($sync)->toThrow(FeedException::class, 'DTD');
    expect($sync)->toThrow(FeedException::class, 'snapshot');
    JobSource::whereSlug('metro')->update(['priority' => 10]);
    expect(ExternalJob::visible()->sole()->source->slug)->toBe('thejobsapi');
    JobSource::whereSlug('thejobsapi')->update(['is_enabled' => false]);
    expect(ExternalJob::visible()->sole()->source->slug)->toBe('metro');
});

test('any distance live search omits geographic restrictions for a city or ZIP', function () {
    config(['job-feeds.metro' => ['driver' => 'live'] + $this->partner]);
    JobSource::provider('metro')->forceFill(['is_enabled' => true])->save();
    Http::fakeSequence()->push(['complete' => true, 'count' => 0, 'jobs' => []]);
    Livewire::test(JobBoard::class)->set('keywords', 'Parts')->set('location', '92555')->set('radius', 'any')
        ->call('searchPartner', 'metro');
    Http::assertSent(fn ($request) => $request['country'] === 'US' && $request['q'] === 'Parts'
        && ! isset($request['radius']) && ! filled($request['location'] ?? null));
});

test('live search only runs by request, stores no jobs and expires outbound tickets', function () {
    config(['job-feeds.metro' => ['driver' => 'live'] + $this->partner]);
    JobSource::provider('metro')->forceFill(['is_enabled' => true])->save();
    $row = ['id' => '55', 'industry' => 'automotive', 'country' => 'US', 'title' => 'Parts Manager', 'company' => 'Sun Motors', 'category' => 'parts-management', 'employment_type' => 'full-time', 'city' => 'Denver', 'state' => 'CO', 'url' => 'https://jobs.example.com/55', 'published_at' => '2026-12-12T12:00:00Z', 'expires_at' => '2027-01-04T12:00:00Z'];
    Http::fakeSequence()->push(['complete' => true, 'count' => 2, 'jobs' => [$row, $row]]);
    $this->get(route('jobs.index'))->assertOk()->assertSee('More openings from Metro Auto');
    $this->artisan('jobs:sync')->assertSuccessful();
    Http::assertNothingSent();
    $component = Livewire::test(JobBoard::class)->set('keywords', 'Parts')->call('searchPartner', 'metro');
    $component->assertReturned(fn ($result) => count($result['jobs']) === 1);
    $ticket = $component->effects['returns'][0]['jobs'][0]['ticket'];
    $path = route('jobs.live.out', 'metro');
    $this->post($path, ['ticket' => 'bad'])->assertNotFound();
    $this->post($path, ['ticket' => $ticket])->assertStatus(303)->assertRedirect($row['url']);
    $this->assertDatabaseCount('external_jobs', 0);
    expect(ProviderMonth::sole()->clicks)->toBe(1);
    $this->travel(16)->minutes();
    $this->post($path, ['ticket' => $ticket])->assertNotFound();
});

test('a truncated last credit preserves the cursor and the API reset can span UTC months', function () {
    ($this->admin)();
    $this->put(route('admin.feeds.settings', 'thejobsapi'), array_map('strval', $this->settings))->assertSessionHasNoErrors();
    Http::fakeSequence()->push([$this->record], 200, ['x-jobs-remaining' => '0', 'x-requests-remaining' => '200', 'x-period-end' => '2027-01-05T00:00:00Z'])
        ->push([]);
    ($this->sync)();
    expect(JobSource::sole()->sync_state['cursor'])->toBe(4100)->and(JobSource::sole()->settings['batch_limit'])->toBe(50);
    $this->travelTo('2027-01-01 12:00:00');
    expect(fn () => ($this->sync)(true))->toThrow(FeedException::class, 'Record budget');
    Http::assertSentCount(1);
    $this->travelTo('2027-01-05 01:00:00');
    ($this->sync)(true);
    Http::assertSentCount(2);
});

test('request limits stop another paid call and a bad page keeps the checkpoint unchanged', function () {
    $source = JobSource::provider('thejobsapi');
    $source->forceFill(['settings' => ['monthly_requests' => 2]])->save();
    Http::fakeSequence()->push([$this->record])->push(['unexpected' => true]);
    ($this->sync)();
    $state = $source->refresh()->sync_state;
    $this->travel(6)->hours();
    expect(fn () => ($this->sync)())->toThrow(FeedException::class, 'Unexpected response');
    expect(fn () => ($this->sync)())->toThrow(FeedException::class, 'Request budget');
    expect($source->refresh()->sync_state)->toEqual($state)->and(ExternalJob::visible()->count())->toBe(1);
    Http::assertSentCount(2);
});

test('scheduled retention is opt in and monthly clicks survive pruning', function () {
    Http::fakeSequence()->push([$this->record]);
    ($this->sync)();
    $job = ExternalJob::sole();
    $this->get(route('jobs.out', ['partner', $job->id]))->assertRedirect();
    $job->forceFill(['withdrawn_at' => now()])->save();
    $this->travelTo('2026-12-18 03:20:00');
    $this->runScheduledCallbacks();
    expect(ExternalJob::count())->toBe(1);
    JobSource::sole()->forceFill(['settings' => ['retention_days' => 2]])->save();
    $this->travelTo('2026-12-19 03:20:00');
    $this->runScheduledCallbacks();
    expect(ExternalJob::count())->toBe(0)->and(ProviderMonth::sole()->clicks)->toBe(1);
});

test('a missed daily check streams the monthly expiry list across split IDs and keeps unrelated listings', function () {
    $other = ['id' => 4200] + $this->record;
    // Split 4100 across a 64 KiB read, with an unrelated ID on each side.
    $expiry = '['.str_repeat('7,', 32766).'4100,'.str_repeat('8,', 35000).'4100]';
    Http::fakeSequence()->push([$this->record, $other])->push($expiry)->push([])->push([]);
    ($this->sync)();
    $this->travel(4)->days();
    $run = ($this->sync)();
    expect($run->removed)->toBe(1)
        ->and(ExternalJob::whereNull('withdrawn_at')->sole()->external_id)->toBe('4200')
        ->and(JobSource::sole()->sync_state['expiry_day'])->toBe('2026-12-19')
        ->and(ProviderMonth::sole()->records)->toBe(2)
        ->and(ProviderMonth::sole()->requests)->toBe(4);
    Http::assertSent(fn (Request $r) => str_contains($r->url(), '/expired-ats?country=US&time_frame=1m'));
});

test('invalid expiry data preserves every listing and the checkpoint', function (string $expiry) {
    Http::fakeSequence()->push([$this->record])->push($expiry);
    ($this->sync)();
    $state = JobSource::sole()->sync_state;
    $this->travel(2)->days();

    expect(fn () => ($this->sync)())->toThrow(FeedException::class, 'Invalid expiry list')
        ->and(JobSource::sole()->sync_state)->toEqual($state)
        ->and(ExternalJob::sole()->withdrawn_at)->toBeNull();
    Http::assertSentCount(2);
})->with(['[4100,'.str_repeat('1,', 33000).'0]', '[4100,]', '["4100"]', '[4100', '{"0":4100}', '[-1]', '[1.5]']);

test('a feed size failure is distinguishable from a transport failure without exposing private details', function () {
    Http::fakeSequence()->push('secret payload')->pushFailedConnection('secret details');
    $client = app(FeedClient::class);
    $url = 'https://feed.example.com/partner';
    expect(fn () => $client->request($url, maxBytes: 10))->toThrow(FeedException::class, 'Feed exceeds the response size limit of 10 bytes.')
        ->and(fn () => $client->request($url))->toThrow(FeedException::class, 'Could not download the feed. Check connectivity and retry.');
});

test('only expiry downloads can pass the old cap and wrapped progress failures retain the size error', function () {
    $bytes = 135543824;
    Http::fake(function (Request $request, array $options) use (&$bytes) {
        try {
            $options['progress'](0, $bytes, 0, 0);
        } catch (FeedException $exception) {
            throw new RuntimeException('Private transport details', previous: $exception);
        }

        return Http::response([]);
    });
    $source = JobSource::provider('thejobsapi');
    $client = new JobsApiClient(app(FeedClient::class), $source->slug, $source->policy()->values);
    expect($client->expired('1m', ['4100']))->toBe([])
        ->and(fn () => $client->page('active-ats', ['limit' => 1]))->toThrow(FeedException::class, 'Feed exceeds the response size limit of 8,388,608 bytes.');

    $bytes = 256 * 1024 * 1024 + 1;
    expect(fn () => $client->expired('1m', ['4100']))->toThrow(FeedException::class, 'Feed exceeds the response size limit of 268,435,456 bytes.');
});
