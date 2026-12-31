<?php

use App\Enums\LinkType;
use App\Jobs\SendJobAlert;
use App\Models\ExternalJob;
use App\Models\JobAlert;
use App\Models\JobListing;
use App\Models\JobSource;
use App\Models\User;
use App\Notifications\JobAlertMatches;
use App\Services\PlatformAnalytics;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schedule;

beforeEach(function () {
    $this->travelTo('2027-03-13 12:00:30 UTC');
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    $this->candidate = User::factory()->create()->assignRole('candidate');
    $this->actingAs($this->candidate);
    Notification::fake();
    $this->remote = ['workplace' => 'remote', 'city' => null, 'state_code' => null, 'zip_code' => null];
    $this->input = ['name' => 'All jobs', 'frequency' => 'instant'];
    $this->store = route('candidate.alerts.store');
    $this->partner = function () {
        config(['job-feeds.thejobsapi.token' => 'fake', 'job-feeds.thejobsapi.alerts' => true]);
        $source = JobSource::provider('thejobsapi');
        $source->forceFill(['is_enabled' => true, 'last_synced_at' => now()])->save();

        return ExternalJob::factory()->for($source, 'source')->create(['published_at' => now()->subDays(3)] + $this->remote);
    };
});

test('instant checks use minute boundaries, include new imports and deduplicate per recipient and channel', function () {
    expect(collect(Schedule::events())->firstWhere('description', 'jobs:alerts')->expression)->toBe('* * * * *');
    $this->post($this->store, $this->input)->assertSessionHasNoErrors();
    $this->post($this->store, ['name' => 'Tech', 'q' => 'Technician', 'frequency' => 'daily'])->assertSessionHasNoErrors();
    $instant = JobAlert::first();
    expect($instant->next_check_at->toTimeString())->toBe('12:01:00');
    $this->travel(5)->seconds();
    $job = ($this->partner)();
    $worker = new SendJobAlert($instant->id);
    $worker->handle();
    Notification::assertNothingSent();
    $this->travel(25)->seconds();
    $worker->handle();
    expect($instant->refresh()->next_check_at->toTimeString())->toBe('12:02:00');
    $link = Notification::sent($this->candidate, JobAlertMatches::class)->sole()->matches[0]['url'];
    expect($link)->toStartWith($job->publicUrl().'?via=alerts&digest=');
    $this->get($link)->assertOk();
    $this->get($link)->assertOk();
    expect(DB::table('external_job_alert_deliveries')->whereNotNull('clicked_at')->count())->toBe(1);
    $this->travel(1)->day();
    (new SendJobAlert(JobAlert::where('frequency', 'daily')->sole()->id))->handle();
    Notification::assertSentToTimes($this->candidate, JobAlertMatches::class, 1);
    $this->assertDatabaseCount('job_alert_sends', 2);
    $this->assertDatabaseCount('external_job_alert_deliveries', 2);
    $this->assertDatabaseCount('job_alert_deliveries', 0);
    expect($this->candidate->inbox()->count())->toBe(1);
});

test('category alerts open the interactive category path in email and the inbox', function () {
    $this->post($this->store, ['category' => 'automotive-technician', 'workplace' => 'remote'] + $this->input)
        ->assertSessionHasNoErrors();
    $alert = JobAlert::sole();
    $this->travel(5)->seconds();
    JobListing::factory()->published()->remote()->create();
    $this->travel(25)->seconds();
    (new SendJobAlert($alert->id))->handle();

    $url = route('jobs.category', 'automotive-technician').'?workplace=remote';
    $email = Notification::sent($this->candidate, JobAlertMatches::class)->sole()->toMail($this->candidate);
    expect($email->viewData['searchUrl'])->toBe($url);
    $this->post(route('notifications.open', $this->candidate->inbox()->sole()->id))->assertRedirect($url);
});

test('idle instant alerts stay off the queue and a later import wakes saved searches only', function () {
    $job = JobListing::factory()->published()->create($this->remote);
    $url = route('candidate.following.store', $job->employer);
    $this->travel(1)->minute();
    $this->put($url)->assertRedirect();
    $this->patch($url, ['frequency' => 'instant'])->assertSessionHasNoErrors();
    $this->post($this->store, $this->input);
    $this->travel(1)->hour();
    $this->artisan('jobs:alerts --dry-run')->expectsOutputToContain('0 alerts due');
    ($this->partner)();
    $this->travel(1)->minute();
    $this->artisan('jobs:alerts --dry-run')->expectsOutputToContain('1 alerts due');
    $this->assertDatabaseCount('job_alert_sends', 0);
    JobListing::factory()->published()->for($job->employer)->create($this->remote);
    $this->travel(1)->minute();
    $this->artisan('jobs:alerts --dry-run')->expectsOutputToContain('2 alerts due');
    $this->patch($url, ['frequency' => 'weekly', 'delivery_time' => '09:00', 'timezone' => 'America/Denver'])->assertSessionHasNoErrors();
    expect($this->candidate->employerFollows()->sole()->next_check_at->toDateTimeString())->toBe('2027-03-20 15:00:00');
});

test('local delivery follows daylight saving and a delayed worker does not shift the hour', function () {
    $data = ['frequency' => 'daily', 'delivery_time' => '08:15', 'timezone' => 'America/New_York'] + $this->input;
    $this->post($this->store, ['delivery_time' => '24:01'] + $data)->assertSessionHasErrors('delivery_time');
    $this->post($this->store, ['timezone' => 'invalid'] + $data)->assertSessionHasErrors('timezone');
    $this->post($this->store, ['timezone' => null] + $data)->assertSessionHasErrors('timezone');
    $this->post($this->store, $data)->assertSessionHasNoErrors();
    $alert = JobAlert::sole();
    expect($alert->next_check_at->toDateTimeString())->toBe('2027-03-13 13:15:00');
    $this->travelTo('2027-03-13 13:32:00 UTC');
    (new SendJobAlert($alert->id))->handle();
    expect($alert->refresh()->next_check_at->toDateTimeString())->toBe('2027-03-14 12:15:00');
    $this->travel(10)->minutes();
    $this->put(route('candidate.alerts.update', $alert), ['frequency' => 'weekly'] + $data)->assertSessionHasNoErrors();
    expect($alert->refresh()->last_checked_at->toTimeString())->toBe('13:32:00')
        ->and($alert->next_check_at->toDateTimeString())->toBe('2027-03-20 12:15:00');
    $this->put(route('candidate.alerts.update', $alert), $this->input + $data)->assertSessionHasNoErrors();
    expect($alert->refresh()->delivery_time)->toBeNull()->and($alert->timezone)->toBeNull();
});

test('preview counts current eligible matches without creating an alert or fetching live jobs', function () {
    $url = route('candidate.alerts.preview');
    JobListing::factory()->published()->create($this->remote);
    JobListing::factory()->published()->create(['apply_url' => 'https://carbizjobs.invalid/example'] + $this->remote);
    ($this->partner)();
    $this->postJson($url, ['q' => 'Technician'])->assertExactJson(['count' => 2]);
    $this->postJson($url, ['q' => 'NoSuchTitle'])->assertExactJson(['count' => 0]);
    config(['job-feeds.thejobsapi.alerts' => false]);
    $this->postJson($url)->assertExactJson(['count' => 1]);
    $this->postJson($url, ['department' => 'missing'])->assertJsonValidationErrors('department');
    $this->actingAs(User::factory()->create()->assignRole('employer'))->postJson($url)->assertForbidden();
    $this->assertDatabaseCount('job_alerts', 0);
    $this->assertDatabaseCount('job_alert_sends', 0);
    Notification::assertNothingSent();
});

test('a one-time test is private and rate limited and does not consume a match or change scheduling', function () {
    $this->post($this->store, $this->input);
    $alert = JobAlert::sole();
    $url = route('candidate.alerts.test', $alert);
    $other = User::factory()->create()->assignRole('candidate');
    $this->actingAs($other)->post($url)->assertNotFound();
    $this->actingAs($this->candidate)->post($url, ['email' => $other->email])->assertSessionHas('notice');
    Notification::assertNothingSentTo($other);
    $mail = Notification::sent($this->candidate, JobAlertMatches::class)->sole();
    expect($mail->test)->toBeTrue()
        ->and((string) $mail->toMail($this->candidate)->render())->toContain('Test job alert', 'No jobs match right now');
    $this->travel(5)->seconds();
    $job = JobListing::factory()->published()->create($this->remote);
    $this->post($url)->assertRedirect();
    $this->post($url)->assertRedirect();
    $this->post($url)->assertTooManyRequests();
    expect(Notification::sent($this->candidate, JobAlertMatches::class)->last()->matches[0]['url'])->toBe($job->publicUrl())
        ->and($alert->fresh()->getAttributes())->toBe($alert->getAttributes());
    $this->assertDatabaseCount('job_alert_sends', 0);
    $this->assertDatabaseCount('job_alert_deliveries', 0);
    $this->travel(1)->minute();
    (new SendJobAlert($alert->id))->handle();
    Notification::assertSentToTimes($this->candidate, JobAlertMatches::class, 4);
});

test('old engagement data expires while deduplication survives', function () {
    $this->post($this->store, $this->input);
    $this->travel(5)->seconds();
    ($this->partner)();
    JobListing::factory()->published()->create($this->remote);
    $this->travel(1)->minute();
    $alert = JobAlert::sole();
    (new SendJobAlert($alert->id))->handle();
    $alert->delete();
    foreach (Notification::sent($this->candidate, JobAlertMatches::class)->sole()->matches as $match) {
        $this->get($match['url'])->assertOk();
    }
    $this->travelTo(now()->addDays(181)->setTime(3, 40));
    $this->runScheduledCallbacks();
    $this->assertDatabaseCount('job_alert_sends', 0);
    foreach (['job_alert_deliveries', 'external_job_alert_deliveries'] as $table) {
        $this->assertDatabaseCount($table, 2);
        $this->assertDatabaseHas($table, ['channel' => 'mail', 'send_id' => null, 'clicked_at' => null]);
    }
});

test('analytics count distinct emailed job links and only the recipients completed Quick Apply', function () {
    $this->post($this->store, $this->input);
    $this->travel(5)->seconds();
    $job = JobListing::factory()->published()->create(['link_type' => LinkType::OnSite, 'apply_url' => null] + $this->remote);
    $job->employer->user->assignRole('employer');
    $this->travel(1)->minute();
    (new SendJobAlert(JobAlert::sole()->id))->handle();
    $link = Notification::sent($this->candidate, JobAlertMatches::class)->sole()->matches[0]['url'];
    $this->get($job->publicUrl('alerts').'&digest=bad')->assertOk();
    $this->get($link, ['User-Agent' => 'PreviewBot'])->assertOk();
    $other = User::factory()->create()->assignRole('candidate');
    $this->actingAs($other)->get($link)->assertOk();
    expect(DB::table('job_alert_deliveries')->whereNotNull('clicked_at')->count())->toBe(0);
    $this->actingAs($this->candidate)->get($link)->assertOk();
    $this->get($link)->assertOk();
    $apply = route('candidate.submissions.create', $job);
    $data = ['experience' => 'Dealer technician', 'published_at' => $job->published_at->timestamp, 'consent' => 1];
    $this->actingAs($other)->post($apply, ['version' => $job->applicationVersion($other)] + $data)->assertRedirect()->assertSessionHasNoErrors();
    expect(DB::table('job_alert_deliveries')->whereNotNull('applied_at')->count())->toBe(0);
    $this->actingAs($this->candidate);
    foreach ([1, 2] as $attempt) {
        $this->post($apply, ['version' => $job->applicationVersion($this->candidate)] + $data)->assertRedirect()->assertSessionHasNoErrors();
    }
    $report = (new PlatformAnalytics(7))->report()['alerts'];
    expect(array_column($report, 'total'))->toBe([1, 1, 1, 1]);
    $this->actingAs(User::factory()->create()->assignRole('admin'))->get(route('admin.analytics'))->assertOk()
        ->assertSee('Email job clicks')->assertSee('Quick Apply submissions')->assertDontSee($this->candidate->email);
});
