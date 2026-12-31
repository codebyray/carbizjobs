<?php

use App\Actions\SyncJobFeed;
use App\Models\AdminAuditEvent;
use App\Models\Employer;
use App\Models\ExternalJob;
use App\Models\JobImportRun;
use App\Models\JobListing;
use App\Models\JobSource;
use App\Models\State;
use App\Models\User;
use App\Models\ZipCode;
use App\Services\Feeds\FeedException;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->freezeSecond();
    $this->seed([JobTaxonomySeeder::class, RolesAndPermissionsSeeder::class]);
    State::insert([['code' => 'CA', 'name' => 'California'], ['code' => 'CO', 'name' => 'Colorado']]);
    ZipCode::insert(['code' => '92555', 'state_code' => 'CA', 'city' => 'Moreno Valley', 'aliases' => '[]']);
    Http::preventStrayRequests();

    $this->partner = [
        'name' => 'Motor Careers', 'driver' => 'json', 'url' => 'https://feeds.example.com/jobs',
        'hosts' => ['careers.example.com'], 'token' => 'private-partner-token',
    ];
    config(['job-feeds.dealer' => $this->partner]);
    $this->record = [
        'id' => 'auto-123', 'title' => 'Service Advisor', 'company' => 'Evergreen Automotive LLC',
        'category' => 'service-advisor', 'employment_type' => 'full-time', 'industry' => 'automotive',
        'country' => 'US', 'state' => 'CA', 'city' => 'Moreno Valley', 'zip' => '92555',
        'published_at' => now()->subDay()->toIso8601String(), 'expires_at' => now()->addWeek()->toIso8601String(),
        'url' => 'https://careers.example.com/jobs/123?campaign=partner',
        'pay_basis' => 'hourly', 'pay_min_cents' => 2400, 'pay_max_cents' => 3100,
        'summary' => '<b>Join the team</b>',
    ];
    $this->snapshot = fn ($jobs) => ['complete' => true, 'count' => count($jobs), 'jobs' => $jobs];
    $this->sync = fn (string $slug = 'dealer') => app(SyncJobFeed::class)->run($slug, enable: true);
});

test('preview is read only and complete snapshots create, refresh, withdraw and restore jobs', function () {
    $changed = ['title' => 'Senior Service Advisor', 'summary' => null] + $this->record;
    $snapshot = ($this->snapshot)([
        $this->record,
        ['country' => 'CA'] + $this->record,
        ['industry' => 'nursing'] + $this->record,
        ['expires_at' => now()->toIso8601String()] + $this->record,
        ['published_at' => now()->addHour()->toIso8601String()] + $this->record,
    ]);
    Http::fakeSequence()->push($snapshot)->push($snapshot)
        ->push(($this->snapshot)([$changed]))->push(($this->snapshot)([]))->push($snapshot);

    $this->artisan('jobs:sync dealer --preview')->expectsOutputToContain('1 eligible · 4 skipped')->assertSuccessful();
    $this->assertDatabaseCount('job_sources', 0);
    $this->assertDatabaseCount('job_import_runs', 0);
    $this->artisan('jobs:sync dealer --enable')->assertSuccessful();
    Http::assertSent(fn (Request $request) => $request->url() === $this->partner['url']
        && $request->hasHeader('Authorization', 'Bearer private-partner-token'));
    $job = ExternalJob::visible()->sole();
    expect($job->summary)->toBe('Join the team')->and($job->source_url)->toBe($this->record['url'])
        ->and($job->category->slug)->toBe('service-advisor')->and($job->deduplication_key)->not->toBeNull();
    $out = route('jobs.out', ['partner', $job->id]);
    $this->followingRedirects()->get(route('home', ['location' => '92555', 'category' => 'service-advisor']))
        ->assertOk()->assertSee('via Motor Careers')->assertSee('$24')->assertSee('View job details');
    $this->get($out)->assertRedirect($job->apply_url);
    $this->artisan('jobs:sync')->assertSuccessful();
    expect($job->refresh()->title)->toBe($changed['title'])->and($job->summary)->toBeNull();
    $this->artisan('jobs:sync')->expectsOutputToContain('1 withdrawn')->assertSuccessful();
    $this->get($out)->assertNotFound();
    $this->artisan('jobs:sync')->assertSuccessful();
    expect(ExternalJob::visible()->sole()->id)->toBe($job->id)->and($job->clicks()->count())->toBe(1);
    $this->assertDatabaseCount('job_import_runs', 4);
});

test('malformed, unsafe and partial snapshots preserve the last good inventory and hide it when stale', function () {
    $sequence = Http::fakeSequence()->push(($this->snapshot)([$this->record]))
        ->push('private-partner-token', 503)->push(['complete' => false, 'count' => 0, 'jobs' => []])
        ->push(['complete' => true, 'count' => 2, 'jobs' => []]);
    foreach ([
        ['url' => 'javascript:alert(1)'], ['url' => 'https://careers.example.com.attacker.org/1'],
        ['url' => 'https://user:pass@careers.example.com/1'], ['zip' => '00000'], ['state' => 'CO'],
        ['category' => 'missing'], ['pay_max_cents' => 10], ['published_at' => 'yesterday'],
    ] as $override) {
        $sequence->push(($this->snapshot)([['title' => 'Should not persist'] + $this->record, $override + ['id' => 'second'] + $this->record]));
    }
    ($this->sync)();
    $source = JobSource::sole();
    $this->travel(2)->hours();
    for ($i = 0; $i < 11; $i++) {
        expect(fn () => ($this->sync)())->toThrow(FeedException::class);
    }
    expect(ExternalJob::visible()->sole()->title)->toBe($this->record['title'])
        ->and($source->fresh()->last_synced_at->eq($source->last_synced_at))->toBeTrue()
        ->and(JobImportRun::whereStatus('failed')->count())->toBe(11)
        ->and(JobImportRun::pluck('error')->implode(' '))->not->toContain('private-partner-token');
    $this->travel(34)->hours();
    expect(ExternalJob::visible()->count())->toBe(0);
});

test('a matching direct job wins and the oldest available partner is the fallback', function () {
    config(['job-feeds.other' => ['name' => 'Second Board'] + $this->partner]);
    Http::fake(['*' => Http::response(($this->snapshot)([$this->record]))]);
    ($this->sync)();
    ($this->sync)('other');
    $first = ExternalJob::visible()->sole();
    $second = ExternalJob::latest('id')->first();
    expect($first->source->slug)->toBe('dealer')->and($second->source->slug)->toBe('other');
    $this->get(route('jobs.out', ['partner', $second->id]))->assertNotFound();
    $company = Employer::factory()->active()->create(['name' => 'Evergreen Automotive']);
    $direct = JobListing::factory()->for($company)->published()->create(['title' => 'SERVICE-advisor']);
    expect($direct->deduplication_key)->toBe($first->deduplication_key)->and(ExternalJob::visible()->count())->toBe(0);
    $this->get(route('jobs.out', ['partner', $first->id]))->assertNotFound();
    $direct->update(['title' => 'Parts Manager']);
    expect(ExternalJob::visible()->sole()->id)->toBe($first->id);
    $direct->update(['title' => 'Service Advisor']);
    $company->update(['name' => 'Different Dealer']);
    expect(ExternalJob::visible()->sole()->id)->toBe($first->id);
    $first->source->forceFill(['is_enabled' => false])->save();
    expect(ExternalJob::visible()->sole()->id)->toBe($second->id);
});

test('only authorized admins can preview, enable and pause configured feeds', function () {
    Http::fake(['*' => Http::response(($this->snapshot)([$this->record]))]);
    $page = route('admin.feeds.index');
    $action = route('admin.feeds.update', 'dealer');
    $this->get($page)->assertRedirect(route('login'));
    foreach (['candidate', 'employer'] as $role) {
        $this->actingAs(User::factory()->create()->assignRole($role))->get($page)->assertForbidden();
        $this->post($action, ['action' => 'enable'])->assertForbidden();
    }
    $this->actingAs(User::factory()->create()->givePermissionTo('admin.access'))->get($page)->assertForbidden();
    $this->actingAs(User::factory()->create()->assignRole('admin'));
    $this->post(route('admin.feeds.update', 'unknown'), ['action' => 'enable'])->assertNotFound();
    $this->post($action, ['action' => 'sync'])->assertSessionHasErrors('feed');
    Http::assertNothingSent();
    $this->post($action, ['action' => 'preview'])->assertRedirect($page);
    $this->assertDatabaseCount('external_jobs', 0);
    $this->post($action, ['action' => 'enable', 'url' => 'https://ignored.example.com'])->assertRedirect($page);
    $this->get($page)->assertOk()->assertSee('1 visible on the board')->assertSee('Completed')->assertDontSee('private-partner-token');
    $this->post($action, ['action' => 'pause'])->assertRedirect($page);
    $this->get($page)->assertOk()->assertSee('0 visible on the board');
    $this->artisan('jobs:sync')->assertSuccessful();
    Http::assertSentCount(2);
    expect(ExternalJob::visible()->exists())->toBeFalse();
    $events = AdminAuditEvent::orderBy('id')->get();
    expect($events->pluck('action')->all())->toBe(['feed-sync', 'feed-preview', 'feed-enable', 'feed-pause'])
        ->and($events->pluck('outcome')->all())->toBe(['failed', 'completed', 'completed', 'completed'])
        ->and($events[1]->change_set['Eligible'])->toBe([null, 1])
        ->and($events[2]->change_set['Enabled'])->toBe([false, true])
        ->and($events[3]->change_set['Enabled'])->toBe([true, false]);
    $this->get(route('admin.audit.show', $events[1]))->assertOk()->assertSee('dealer')->assertDontSee('private-partner-token');
});

test('concurrent syncs cannot write competing snapshots', function () {
    $lock = Cache::lock('jobs:sync:dealer', 60);
    $lock->get();
    try {
        $this->artisan('jobs:sync dealer --enable')->assertFailed();
        Http::assertNothingSent();
    } finally {
        $lock->release();
    }
});

test('USAJOBS handles live field casing, paginated responses, public US locations and Eastern closing times', function () {
    $this->travelTo(now()->parse('2026-06-01T15:00:00Z'));
    $record = [
        'usajobsControlNumber' => 123456,
        'positionTitle' => 'Automotive Mechanic',
        'positionOpeningStatus' => 'Accepting applications',
        'hiringAgencyName' => 'Test Agency',
        'positionOpenDate' => '2026-05-30',
        'positionCloseDate' => '2026-06-01',
        'salaryType' => 'Per Hour', 'minimumSalary' => 24.5, 'maximumSalary' => 35,
        'workSchedule' => 'Full-time',
        'hiringpaths' => [['hiringPath' => 'The public']],
        'jobcategories' => [['series' => '5823']],
        'positionlocations' => [
            ['positionLocationCity' => 'Berlin', 'positionLocationState' => null, 'positionLocationCountry' => 'Germany'],
            ['positionLocationCity' => 'Denver', 'positionLocationState' => 'Colorado', 'positionLocationCountry' => 'United States'],
        ],
    ];
    $second = array_diff_key($record, array_flip(['hiringpaths', 'jobcategories', 'positionlocations']));
    $second = [
        'usajobsControlNumber' => 987654, 'positionTitle' => 'Auto Worker',
        'jobCategories' => $record['jobcategories'], 'positionLocations' => $record['positionlocations'],
        'hiringPaths' => $record['hiringpaths'],
    ] + $second;

    Http::fakeSequence()->push([
        'paging' => ['metadata' => ['totalCount' => 6], 'next' => '/api/historicjoa?continuationtoken=page2'],
        'data' => [
            $record,
            ['positionOpeningStatus' => 'Job canceled'] + $record,
            ['hiringpaths' => [['hiringPath' => 'Agency employees']]] + $record,
            ['jobcategories' => [['series' => '2210']]] + $record,
            ['positionlocations' => [$record['positionlocations'][0]]] + $record,
        ],
    ])->push(['data' => [$second]]);
    $run = ($this->sync)('usajobs');
    expect($run->imported)->toBe(2)->and($run->skipped)->toBe(4);
    Http::assertSent(fn (Request $r) => str_starts_with($r->url(), 'https://data.usajobs.gov/api/historicjoa?PositionSeries=5823')
        && str_contains($r->url(), 'continuationtoken=page2'));
    $job = ExternalJob::visible()->where('external_id', '123456')->sole();
    expect($job->city)->toBe('Denver')->and($job->state_code)->toBe('CO')
        ->and($job->pay_min_cents)->toBe(2450)->and($job->apply_url)->toBe('https://www.usajobs.gov/job/123456')
        ->and($job->expires_at->toDateTimeString())->toBe('2026-06-02 04:00:00');
    $this->get(route('home'))->assertOk()->assertSee('via USAJOBS')->assertSee('Closes Jun 1, 2026');
    $this->travelTo($job->expires_at);
    $this->get(route('jobs.out', ['partner', $job->id]))->assertNotFound();
});

test('a truncated USAJOBS response never publishes a partial snapshot', function () {
    Http::fakeSequence()->push(['paging' => ['metadata' => ['totalCount' => 20]], 'data' => []]);
    $this->artisan('jobs:sync usajobs --enable')->assertFailed();
    expect(JobSource::sole()->is_enabled)->toBeFalse()->and(JobImportRun::sole()->status)->toBe('failed');
});

test('city-only locations match a ZIP radius without a fabricated distance or an exact ZIP match', function () {
    ZipCode::whereKey('92555')->update(['latitude' => 33.91, 'longitude' => -117.18]);
    Http::fake(['*' => Http::response(($this->snapshot)([['zip' => null] + $this->record]))]);
    ($this->sync)();
    $this->get(route('home', ['location' => '92555']))->assertSee('via Motor Careers')->assertDontSee('Under 1 mi');
    $this->get(route('home', ['location' => '92555', 'radius' => '0']))->assertDontSee('via Motor Careers');
});

test('remote dealership jobs are limited to the stated US eligibility', function () {
    $remote = ['workplace' => 'remote', 'eligible_states' => ['CO'], 'zip' => null, 'city' => null, 'state' => null];
    Http::fake(['*' => Http::response(($this->snapshot)([$remote + $this->record]))]);
    ($this->sync)();
    $this->get(route('home', ['states' => 'CO']))->assertSee('via Motor Careers');
    $this->get(route('home', ['states' => 'CA']))->assertDontSee('via Motor Careers');
});

test('a failed import notifies staff without raw errors or preview notifications', function () {
    $admin = User::factory()->create()->assignRole('admin');
    Http::fake(['*' => Http::response('sensitive upstream message', 500)]);
    expect(fn () => app(SyncJobFeed::class)->run('dealer', preview: true))->toThrow(FeedException::class);
    expect($admin->inbox()->count())->toBe(0);
    expect(fn () => ($this->sync)())->toThrow(FeedException::class);
    $item = $admin->inbox()->sole();
    expect($item->topic)->toBe('feeds')->and(json_encode($item->data))->not->toContain('sensitive upstream message', 'private-partner-token');
});
