<?php

use App\Actions\ReviewSubmission;
use App\Actions\SyncEmployerFeed;
use App\Enums\ListingStatus;
use App\Jobs\RefreshEmployerFeed;
use App\Models\AdminAuditEvent;
use App\Models\Employer;
use App\Models\EmployerFeed;
use App\Models\JobListing;
use App\Models\PlatformSetting;
use App\Models\State;
use App\Models\User;
use App\Models\ZipCode;
use App\Services\Feeds\FeedAddress;
use App\Services\Feeds\FeedException;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Bus\UniqueLock;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    $this->freezeSecond();
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    State::insert(['code' => 'CA', 'name' => 'California']);
    ZipCode::insert(['code' => '92555', 'state_code' => 'CA', 'city' => 'Moreno Valley', 'aliases' => '[]']);
    Http::preventStrayRequests();
    app()->instance(FeedAddress::class, new class extends FeedAddress
    {
        protected function resolve(string $host): array
        {
            return ['1.1.1.1'];
        }
    });
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->admin = User::factory()->create()->assignRole('admin');
    $this->company = Employer::factory()->for($this->owner)->active()->create(['name' => 'Summit Auto']);
    $this->data = ['company' => $this->company->id, 'revision' => 0, 'format' => 'json',
        'url' => 'https://feeds.example.com/jobs', 'application_host' => 'careers.example.com'];
    $this->feed = EmployerFeed::forceCreate(['employer_id' => $this->company->id, 'status' => 'active',
        'format' => 'json', 'url' => $this->data['url'], 'application_host' => 'careers.example.com']);
    $this->row = [
        'id' => 'Sales-123', 'title' => 'Service Advisor', 'category' => 'service-advisor',
        'employment_type' => 'full-time', 'industry' => 'automotive', 'country' => 'US',
        'city' => 'Moreno Valley', 'state' => 'CA', 'zip' => '92555',
        'url' => 'https://careers.example.com/jobs/123', 'description' => '<p>Join us</p>',
        'published_at' => now()->subDay()->toIso8601String(), 'expires_at' => now()->addDays(60)->toIso8601String(),
    ];
    $this->snapshot = fn ($jobs) => ['complete' => true, 'count' => count($jobs), 'jobs' => $jobs];
    $this->sync = fn () => app(SyncEmployerFeed::class)->run($this->feed->id, 1, 'scheduled');
});

test('owner requests approval, staff review is versioned and only approved feeds are queued', function () {
    // Fake workers leave their uniqueness locks in place. Isolate those from other runs.
    config(['cache.default' => 'array']);
    Queue::fake();
    $this->feed->delete();
    $this->actingAs($this->owner)->post(route('employer.feeds.save'), $this->data)->assertSessionHasNoErrors();
    $feed = EmployerFeed::sole();
    expect($feed->status)->toBe('pending');
    $this->artisan('employer-feeds:sync')->assertSuccessful();
    Queue::assertNothingPushed();
    $url = route('admin.employer-feeds.review', $feed);
    $this->post($url, ['revision' => 1, 'decision' => 'approve'])->assertForbidden();
    $this->actingAs($this->admin)->post($url, ['revision' => 0, 'decision' => 'approve'])->assertSessionHasErrors('revision');
    $this->post($url, ['revision' => 1, 'decision' => 'approve'])->assertSessionHasNoErrors();
    expect($feed->refresh()->status)->toBe('active')->and(AdminAuditEvent::sole()->action)->toBe('employer-feed-approve');
    Queue::assertPushed(RefreshEmployerFeed::class, fn ($job) => $job->revision === 2 && $job->trigger === 'approval');
    $this->artisan('employer-feeds:sync')->assertSuccessful();
    Queue::assertPushedTimes(RefreshEmployerFeed::class, 1);
    app(UniqueLock::class)->release(Queue::pushed(RefreshEmployerFeed::class)->first());
    $this->travel(6)->hours();
    $this->artisan('employer-feeds:sync')->assertSuccessful();
    Queue::assertPushed(RefreshEmployerFeed::class, fn ($job) => $job->trigger === 'scheduled');
    $manage = route('employer.feeds.manage', $feed);
    $this->actingAs($this->owner)->post($manage, ['action' => 'pause', 'revision' => 2])->assertSessionHasNoErrors();
    expect($feed->refresh()->status)->toBe('paused');
    $this->post($manage, ['action' => 'resume', 'revision' => 3])->assertSessionHasNoErrors();
    $this->post(route('employer.feeds.save'), ['revision' => 4, 'format' => 'xml'] + $this->data)->assertSessionHasNoErrors();
    expect($feed->refresh()->status)->toBe('pending');
    (new RefreshEmployerFeed($feed->id, 4, 'manual'))->handle(app(SyncEmployerFeed::class));
    Http::assertNothingSent();
});

test('feed positions follow review, use stable ids, and retain the first term after an update', function () {
    $first = ($this->snapshot)([$this->row]);
    $changed = ($this->snapshot)([['title' => 'Senior Service Advisor', 'id' => 'SALES-123'] + $this->row]);
    Http::fakeSequence()->push($first)->push($first)->push($changed);
    expect(($this->sync)()->added)->toBe(1);
    $job = JobListing::sole();
    expect($job->status)->toBe(ListingStatus::Pending)->and($job->description)->toBe('Join us')
        ->and(JobListing::visible()->count())->toBe(0);
    $approve = fn () => $this->actingAs($this->admin)->post(route('admin.listings.review', $job), [
        'action' => 'publish', 'version' => ReviewSubmission::version($this->company->fresh(), $job->fresh()),
    ])->assertSessionHasNoErrors();
    $approve();
    $end = $job->refresh()->expires_at;
    $this->travel(2)->days();
    expect(($this->sync)()->unchanged)->toBe(1)->and($job->refresh()->status)->toBe(ListingStatus::Published);
    expect(($this->sync)()->changed)->toBe(1)->and(JobListing::sole()->id)->toBe($job->id)
        ->and($job->refresh()->status)->toBe(ListingStatus::Pending)->and($job->title)->toBe('Senior Service Advisor');
    $approve();
    expect($job->refresh()->expires_at->equalTo($end))->toBeTrue();
});

test('automatic publication honors source deadlines and never closes manual listings or overrides staff', function () {
    PlatformSetting::findOrFail(1)->forceFill(['options' => ['review_jobs' => false]])->save();
    $manual = JobListing::factory()->for($this->company)->published()->create();
    $first = ['expires_at' => now()->addDays(3)->toIso8601String()] + $this->row;
    $second = ['id' => 'two', 'title' => 'Parts Advisor'] + $this->row;
    $updated = ['title' => 'Senior Advisor'] + $first;
    Http::fakeSequence()->push(($this->snapshot)([$first, $second]))
        ->push(($this->snapshot)([$updated, $second]))
        ->push(($this->snapshot)([['id' => 'Sales-123', 'status' => 'closed'], $second]))
        ->push(($this->snapshot)([]));
    expect(($this->sync)()->added)->toBe(2);
    $job = $this->feed->listings()->oldest('id')->first();
    expect($job->expires_at->equalTo(now()->addDays(3)))->toBeTrue();
    $other = $this->feed->listings()->latest('id')->first();
    $other->forceFill(['status' => 'archived'])->save();
    $result = ($this->sync)();
    expect($result->changed)->toBe(1)->and($result->skipped)->toBe(1)
        ->and($job->refresh()->status)->toBe(ListingStatus::Published)->and($other->refresh()->status)->toBe(ListingStatus::Archived);
    expect(($this->sync)()->closed)->toBe(1)->and(($this->sync)()->closed)->toBe(0)
        ->and(JobListing::visible()->sole()->id)->toBe($manual->id);
});

test('invalid snapshots preserve listings, notify once per incident, recover and close missing jobs', function () {
    $good = ($this->snapshot)([$this->row]);
    Http::fakeSequence()->push($good)->push(['complete' => false, 'count' => 0, 'jobs' => []])
        ->push(($this->snapshot)([$this->row, $this->row]))
        ->push(($this->snapshot)([['url' => 'https://unknown.example.org'] + $this->row]))
        ->push($good)->push('private diagnostic', 500)->push(($this->snapshot)([]));
    ($this->sync)();
    $this->admin->notifications()->delete();
    foreach (range(1, 3) as $attempt) {
        expect(($this->sync)()->error)->not->toBeNull()->and(JobListing::sole()->status)->toBe(ListingStatus::Pending);
    }
    expect($this->owner->inbox()->count())->toBe(1)->and($this->admin->inbox()->count())->toBe(1);
    ($this->sync)();
    expect($this->feed->refresh()->failing_since)->toBeNull();
    expect(($this->sync)()->error)->not->toContain('private diagnostic')->and($this->owner->inbox()->count())->toBe(2);
    expect(($this->sync)()->closed)->toBe(1)->and(JobListing::sole()->status)->toBe(ListingStatus::Archived)
        ->and($this->feed->runs()->count())->toBe(7);
});

test('JSON automotive changes follow review and a failed snapshot leaves every field intact', function () {
    $row = $this->row + [
        'ase_certifications' => ['A5', 'A6'], 'preferred_manufacturer_certifications' => ['Ford Master'],
        'vehicle_brands' => ['Ford', 'Lincoln'], 'guaranteed_hours' => 35,
        'required_equipment' => ['Scan tools'], 'preferred_specialties' => ['Diesel'],
        'program_type' => 'trainee', 'program_months' => 3, 'mentorship' => true,
        'sign_on_bonus' => 2000, 'paid_training' => false, 'experience_years' => 0, 'work_schedule' => 'night',
    ];
    $full = ($this->snapshot)([$row]);
    Http::fakeSequence()->push($full)->push($full)
        ->push(($this->snapshot)([['guaranteed_hours' => true] + $row]))
        ->push(($this->snapshot)([['experience_years' => 3] + $this->row]));
    expect(($this->sync)()->added)->toBe(1);
    $job = JobListing::sole();
    expect($job->ase_certifications)->toBe(['A5', 'A6'])->and($job->experience_years)->toBe(0)
        ->and($job->preferred_manufacturer_certifications)->toBe(['Ford Master'])
        ->and($job->required_equipment)->toBe(['Scan tools'])->and($job->preferred_specialties)->toBe(['Diesel'])
        ->and($job->program_type)->toBe('trainee')->and($job->program_months)->toBe(3)
        ->and($job->paid_training)->toBeFalse()->and(($this->sync)()->unchanged)->toBe(1);
    $job->forceFill(['status' => ListingStatus::Published])->save();
    expect(($this->sync)()->error)->toContain('guaranteed_hours')
        ->and($job->refresh()->sign_on_bonus)->toBe(2000)->and($job->status)->toBe(ListingStatus::Published);
    expect(($this->sync)()->changed)->toBe(1)->and($job->refresh()->experience_years)->toBe(3)
        ->and($job->program_type)->toBeNull()->and($job->mentorship)->toBeNull()
        ->and($job->paid_training)->toBeNull()->and($job->vehicle_brands)->toBeNull()
        ->and($job->preferred_manufacturer_certifications)->toBeNull()
        ->and($job->sign_on_bonus)->toBeNull()->and($job->status)->toBe(ListingStatus::Pending);
});

test('xml jobs are parsed, scoped to one company and deduplicated against manual jobs', function () {
    $this->feed->forceFill(['format' => 'xml'])->save();
    $xml = '<jobs complete="true" count="1"><job>';
    foreach ($this->row as $key => $value) {
        $xml .= "<$key>".htmlspecialchars($value)."</$key>";
    }
    $xml .= '<specialties>Diagnostics|Brakes</specialties><paid_training>yes</paid_training><weekends>none</weekends></job></jobs>';
    Http::fakeSequence()->push($xml)->push($xml)->push('<jobs complete="true" count="0">invalid</jobs>');
    $manual = JobListing::factory()->for($this->company)->create(['title' => $this->row['title']]);
    expect(($this->sync)()->skipped)->toBe(1);
    $manual->delete();
    expect(($this->sync)()->added)->toBe(1)->and(($this->sync)()->error)->not->toBeNull();
    expect(JobListing::sole()->specialties)->toBe(['Diagnostics', 'Brakes'])->and(JobListing::sole()->paid_training)->toBeTrue();
    $this->actingAs($this->admin)->post(route('admin.employer-feeds.review', $this->feed),
        ['decision' => 'revoke', 'revision' => 1, 'notes' => 'Source changed'])->assertSessionHasNoErrors();
    expect(JobListing::sole()->status)->toBe(ListingStatus::Archived)->and(($this->sync)())->toBeNull();
});

test('a changed rejection requires another review and a paused platform still closes missing jobs', function () {
    $first = ($this->snapshot)([$this->row]);
    $next = ($this->snapshot)([['title' => 'Corrected title'] + $this->row]);
    Http::fakeSequence()->push($first)->push($first)->push($next)->push($first)->push(($this->snapshot)([]));
    ($this->sync)();
    $job = JobListing::sole();
    $job->forceFill(['status' => 'rejected', 'review_notes' => 'Clarify the title'])->save();
    $this->actingAs($this->owner)->get(route('employer.listings.show', $job))->assertOk()->assertSee('Correct the job in your feed');
    $this->get(route('employer.listings.edit', $job))->assertForbidden();
    $this->post(route('employer.listings.renew', $job))->assertForbidden();
    $this->actingAs($this->admin)->get(route('admin.listings.show', $job))->assertOk()->assertSee('View feed');
    $this->get(route('admin.employer-feeds.show', $this->feed))->assertOk()->assertSee('1 new');
    request()->attributes->set(PlatformSetting::class, ['review_jobs' => false]);
    expect(($this->sync)()->unchanged)->toBe(1)->and($job->refresh()->status)->toBe(ListingStatus::Rejected);
    expect(($this->sync)()->changed)->toBe(1)->and($job->refresh()->status)->toBe(ListingStatus::Pending);
    request()->attributes->set(PlatformSetting::class, ['posting' => false]);
    expect(($this->sync)()->skipped)->toBe(1)->and($job->refresh()->title)->toBe('Corrected title');
    expect(($this->sync)()->closed)->toBe(1)->and($job->refresh()->status)->toBe(ListingStatus::Archived);
});

test('a mid-download pause discards the snapshot', function () {
    Http::fake(function () {
        $this->feed->forceFill(['status' => 'paused', 'revision' => 2])->save();

        return Http::response(($this->snapshot)([$this->row]));
    });
    expect(($this->sync)())->toBeNull()->and(JobListing::count())->toBe(0)->and($this->feed->runs()->count())->toBe(0);
});

test('an unapproved employer identity rejects even a partially valid file', function () {
    Http::fakeSequence()->push(($this->snapshot)([$this->row, ['id' => 'different', 'company' => 'Other Motors'] + $this->row]));
    expect(($this->sync)()->error)->toContain('Record 2')->and(JobListing::count())->toBe(0);
});

test('only approved owners can manage a feed and destinations are restricted', function () {
    foreach (['http://example.com', 'https://example.com/?key=secret', 'https://127.0.0.1', 'https://user@example.com', 'https://example.com:9090'] as $bad) {
        $this->actingAs($this->owner)->post(route('employer.feeds.save'), ['url' => $bad] + $this->data)->assertSessionHasErrors('url');
    }
    $this->actingAs(User::factory()->create()->assignRole('employer'));
    $this->get(route('employer.feeds.show', $this->feed))->assertNotFound();
    $this->post(route('employer.feeds.manage', $this->feed), ['revision' => 1, 'action' => 'pause'])->assertNotFound();
    $private = new class extends FeedAddress
    {
        protected function resolve(string $host): array
        {
            return ['10.0.0.3'];
        }
    };
    expect(fn () => $private->options($this->data['url']))->toThrow(FeedException::class);
    $this->company->forceFill(['status' => 'suspended'])->save();
    expect(($this->sync)())->toBeNull();
    Http::assertNothingSent();
});
