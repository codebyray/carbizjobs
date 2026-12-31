<?php

use App\Jobs\SendJobAlert;
use App\Livewire\JobBoard;
use App\Models\ExternalJob;
use App\Models\JobAlert;
use App\Models\JobListing;
use App\Models\JobSource;
use App\Models\SavedJob;
use App\Models\State;
use App\Models\User;
use App\Models\ZipCode;
use App\Notifications\JobAlertMatches;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Mail\Markdown;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo('2026-12-20 12:15:00');
    $this->seed([JobTaxonomySeeder::class, RolesAndPermissionsSeeder::class]);
    State::insert([['code' => 'CA', 'name' => 'California'], ['code' => 'CO', 'name' => 'Colorado']]);
    ZipCode::insert(['code' => '92555', 'state_code' => 'CA', 'city' => 'Moreno Valley', 'aliases' => '[]', 'latitude' => 33.91, 'longitude' => -117.18]);
    $this->candidate = User::factory()->create()->assignRole('candidate');
    $this->profile = ['name' => 'My technician jobs', 'frequency' => 'daily', 'q' => 'Technician', 'location' => '92555', 'radius' => '25', 'type' => ['full-time'], 'pay' => 'hourly-20'];
    $this->pay = ['pay_basis' => 'hourly', 'pay_min_cents' => 2500];
    $this->postAlert = function () {
        $this->actingAs($this->candidate)->post(route('candidate.alerts.store'), $this->profile)->assertSessionHasNoErrors();

        return $this->candidate->jobAlerts()->sole();
    };
    Notification::fake();
});

test('candidates bookmark direct and stored partner jobs on the board and reopen them without recording outbound clicks', function () {
    $job = JobListing::factory()->published()->create(['is_confidential' => true]);
    $partner = ExternalJob::factory()->for(JobSource::factory()->create(['is_enabled' => true]), 'source')->create(['title' => 'Automotive Service Advisor']);
    $this->actingAs($this->candidate);
    Livewire::test(JobBoard::class)->assertSeeHtmlInOrder(['preview-actions', 'View listing', 'Save job', 'Track application', 'Report this job'])
        ->call('setSaved', 'direct', $job->id, true)
        ->assertSeeHtmlInOrder(['title="Remove saved job"', 'preview-actions', 'job-save-action', 'Remove saved job'])
        ->assertDontSee('Unsave job')
        ->assertDispatched('board-toast', message: 'Job saved.')
        ->call('setSaved', 'direct', $job->id, true)
        ->call('setSaved', 'partner', $partner->id, true)
        ->assertDispatched('board-toast', message: 'Job saved.');
    expect(SavedJob::count())->toBe(2);
    $this->get(route('dashboard'))->assertOk()->assertSee('Recently saved')->assertSee('Confidential')->assertDontSee($job->employer->name);
    $this->get(route('candidate.saved'))->assertSee($partner->title)->assertSee($partner->publicUrl())->assertSee($job->publicUrl())->assertSee('Confidential')->assertDontSee($job->employer->name);
    $this->get($job->publicUrl())->assertOk()->assertSeeInOrder(['job-save-action', 'Remove saved job', 'Track application', 'Copy link', 'View saved jobs', 'job-report-action', 'Report this job'])
        ->assertDontSee($job->employer->name)
        ->assertSee(route('jobs.out', ['direct', $job->id]))->assertDontSee($job->apply_url);
    $this->get($partner->publicUrl())->assertOk()->assertSee('Automotive Service Advisor');
    $this->put(route('candidate.bookmark', ['partner', $partner->id]), ['return_to' => 'listing'])->assertRedirect($partner->publicUrl());
    $this->get($partner->publicUrl())->assertSeeInOrder(['portal-toast', 'Job saved.', 'Dismiss notification'])
        ->assertDontSee('follow-message')->assertDontSee('Manage follows');
    $this->assertDatabaseCount('job_clicks', 0);
    $partner->source->forceFill(['is_enabled' => false])->save();
    $this->get($partner->publicUrl())->assertNotFound();
    $this->get(route('candidate.saved'))->assertSee('Listing unavailable')->assertDontSee($partner->title);
    $this->delete(route('candidate.bookmark', ['partner', $partner->id]))->assertRedirect();
    Livewire::test(JobBoard::class)->call('setSaved', 'direct', $job->id, false)
        ->assertDispatched('board-toast', message: 'Job removed from your saved list.');
    expect(SavedJob::count())->toBe(0);
});

test('only verified candidates have candidate actions and alerts', function () {
    $job = JobListing::factory()->published()->create();
    $this->get(route('candidate.saved'))->assertRedirect(route('login'));
    $this->get(route('candidate.alerts.create'))->assertRedirect(route('login'));
    foreach (['admin', 'employer'] as $role) {
        $this->actingAs(User::factory()->create()->assignRole($role));
        $this->get(route('candidate.alerts.index'))->assertForbidden();
        $this->put(route('candidate.bookmark', ['direct', $job->id]))->assertForbidden();
        Livewire::test(JobBoard::class)->call('setSaved', 'direct', $job->id, true)->assertForbidden();
    }
    $this->actingAs(User::factory()->unverified()->create()->assignRole('candidate'));
    $this->get(route('candidate.saved'))->assertRedirect(route('verification.notice'));
    Livewire::test(JobBoard::class)->call('setSaved', 'direct', $job->id, true)->assertForbidden();
    $this->assertDatabaseCount('saved_jobs', 0);
});

test('other candidates cannot edit alerts or remove bookmarks and drafts cannot be saved', function () {
    $alert = ($this->postAlert)();
    $job = JobListing::factory()->published()->create();
    $this->put(route('candidate.bookmark', ['direct', $job->id]))->assertRedirect();
    $this->actingAs(User::factory()->create()->assignRole('candidate'));
    $this->delete(route('candidate.bookmark', ['direct', $job->id]))->assertRedirect();
    $this->get(route('candidate.saved'))->assertDontSee($job->title);
    $this->get(route('candidate.alerts.edit', $alert))->assertNotFound();
    $this->put(route('candidate.alerts.update', $alert), $this->profile)->assertNotFound();
    $this->patch(route('candidate.alerts.status', $alert), ['enabled' => 0])->assertNotFound();
    $this->delete(route('candidate.alerts.delete', $alert))->assertNotFound();
    $draft = JobListing::factory()->create();
    $this->get(route('jobs.show', ['direct', $draft->id]))->assertNotFound();
    $this->put(route('candidate.bookmark', ['direct', $draft->id]))->assertNotFound();
    expect(SavedJob::sole()->user_id)->toBe($this->candidate->id)->and($alert->fresh()->is_enabled)->toBeTrue();
});

test('any distance stays selected when saving a job search as an alert', function () {
    $this->actingAs($this->candidate);
    $this->get(route('candidate.alerts.create', ['location' => '92555', 'radius' => 'any']))
        ->assertOk()->assertSee('value="any" selected', false);
    $this->profile['radius'] = 'any';
    $alert = ($this->postAlert)();
    expect($alert->filters['radius'])->toBe('any');
    $this->get(route('candidate.alerts.index'))->assertSee('92555 · Any distance')->assertDontSee('any mi');
});

test('alert form keeps board filters including exact radius and validates duplicate subscriptions', function () {
    $this->actingAs($this->candidate);
    $this->get(route('candidate.alerts.create', ['q' => 'Technician', 'location' => '92555', 'radius' => '0', 'states' => 'CA,CO', 'department' => 'technicians']))
        ->assertOk()->assertSee('Technician')->assertSee('92555')->assertSee('value="0" selected', false);
    $route = route('candidate.alerts.store');
    $this->post($route, ['category' => 'unknown'] + $this->profile)->assertSessionHasErrors('category');
    $this->post($route, ['frequency' => 'hourly'] + $this->profile)->assertSessionHasErrors('frequency');
    $this->post($route, ['radius' => '1200'] + $this->profile)->assertSessionHasErrors('radius');
    $this->post($route, ['states' => ['CO', 'CA'], 'radius' => '0'] + $this->profile)->assertSessionHasNoErrors();
    $this->post($route, ['states' => ['CA', 'CO'], 'radius' => '0', 'frequency' => 'weekly'] + $this->profile)->assertSessionHasErrors('name');
    $alert = JobAlert::sole();
    expect($alert->filters['radius'])->toBe('0')->and($alert->filters['states'])->toBe('CA,CO');
    $this->get(route('candidate.alerts.index'))->assertOk()->assertSee('My technician jobs')->assertSee('Exact')->assertSee('View matches');
    $this->get(route('candidate.alerts.edit', $alert))->assertOk()->assertSee('Edit job alert');
    $this->put(route('candidate.alerts.update', $alert), ['name' => 'Weekly openings', 'frequency' => 'weekly'])->assertSessionHasNoErrors();
    expect($alert->refresh()->frequency)->toBe('weekly')->and($alert->next_check_at->eq(now()->addWeek()))->toBeTrue();
    $this->patch(route('candidate.alerts.status', $alert), ['enabled' => 0])->assertRedirect();
    expect($alert->refresh()->next_check_at)->toBeNull();
    $this->travel(5)->days();
    $this->patch(route('candidate.alerts.status', $alert), ['enabled' => 1])->assertRedirect();
    expect($alert->refresh()->next_check_at->eq(now()->addWeek()))->toBeTrue();
    $this->delete(route('candidate.alerts.delete', $alert))->assertRedirect();
    $this->assertDatabaseCount('job_alerts', 0);
});

test('scheduled checks queue only due subscriptions and recheck pause or delete before delivery', function () {
    Queue::fake();
    $alert = ($this->postAlert)();
    $this->artisan('jobs:alerts')->assertSuccessful();
    Queue::assertNothingPushed();
    $this->travel(1)->day();
    $this->artisan('jobs:alerts --dry-run')->expectsOutputToContain('1 alerts due')->assertSuccessful();
    Queue::assertNothingPushed();
    $this->artisan('jobs:alerts')->assertSuccessful();
    Queue::assertPushed(SendJobAlert::class, fn ($job) => $job->alertId === $alert->id);
    $this->patch(route('candidate.alerts.status', $alert), ['enabled' => 0]);
    (new SendJobAlert($alert->id))->handle();
    $alert->delete();
    (new SendJobAlert($alert->id))->handle();
    Notification::assertNothingSent();
});

test('daily digest follows board visibility, includes newly imported jobs and does not resend old matches', function () {
    JobListing::factory()->published()->create(['title' => 'Old Technician'] + $this->pay);
    $this->travel(10)->minutes();
    $alert = ($this->postAlert)();
    $this->travel(3)->hours();
    $direct = JobListing::factory()->published()->create(['is_confidential' => true] + $this->pay);
    JobListing::factory()->published()->create(['title' => 'Technician lower pay']);
    JobListing::factory()->published()->create(['title' => 'Technician Demo', 'apply_url' => 'https://carbizjobs.invalid/demo'] + $this->pay);
    JobListing::factory()->published()->create(['title' => 'Technician no longer open', 'expires_at' => now()->addHour()] + $this->pay);
    $source = JobSource::provider('thejobsapi');
    config(['job-feeds.thejobsapi.token' => 'fake']);
    $source->forceFill(['is_enabled' => true, 'last_synced_at' => now()])->save();
    $partner = ExternalJob::factory()->for($source, 'source')->create(['title' => 'Partner Technician', 'published_at' => now()->subDays(4)] + $this->pay);
    ExternalJob::factory()->for($source, 'source')->create(['title' => 'Hidden Technician', 'hidden_at' => now()] + $this->pay);
    ExternalJob::factory()->for($source, 'source')->create(['title' => $direct->title, 'deduplication_key' => $direct->deduplication_key] + $this->pay);
    $this->travel(21)->hours();
    $delivery = new SendJobAlert($alert->id);
    $delivery->handle();
    $delivery->handle();
    Notification::assertSentTo($this->candidate, JobAlertMatches::class, function ($mail) use ($direct, $partner) {
        expect(array_column($mail->matches, 'title'))->toBe([$direct->title, $partner->title])
            ->and($mail->matches[0]['company'])->toBe('Confidential')
            ->and($mail->matches[1]['source'])->toBe('The Jobs API');
        $message = $mail->toMail($this->candidate);
        $html = (string) $message->render();
        expect($html)->toContain('logo_white.png', 'New jobs for you', 'Unsubscribe from this alert', $partner->publicUrl())
            ->not->toContain($direct->employer->name, $partner->apply_url, 'DealerByNet');
        $text = (string) app(Markdown::class)->renderText($message->markdown, $message->data());
        expect($text)->toContain('Partner Technician', 'Unsubscribe', $direct->publicUrl());

        return true;
    });
    $sent = $alert->refresh()->last_sent_at;
    $this->travel(1)->day();
    $delivery->handle();
    Notification::assertSentToTimes($this->candidate, JobAlertMatches::class, 1);
    expect($sent->eq($alert->refresh()->last_sent_at))->toBeTrue()->and($alert->last_checked_at->eq(now()))->toBeTrue();
});

test('invalidated search criteria and unverified recipients suppress mail', function () {
    $alert = ($this->postAlert)();
    $this->travel(1)->day();
    $this->candidate->forceFill(['email_verified_at' => null])->save();
    (new SendJobAlert($alert->id))->handle();
    expect($alert->refresh()->is_enabled)->toBeFalse();
    $this->candidate->forceFill(['email_verified_at' => now()])->save();
    $alert->forceFill(['filters' => ['category' => 'inactive'], 'next_check_at' => now(), 'is_enabled' => true])->save();
    (new SendJobAlert($alert->id))->handle();
    expect($alert->refresh()->is_enabled)->toBeFalse();
    Notification::assertNothingSent();
});

test('unsubscribe needs a signed confirmation and affects only the requested alert', function () {
    $alert = ($this->postAlert)();
    $this->post(route('candidate.alerts.store'), ['name' => 'US jobs', 'frequency' => 'weekly']);
    auth()->logout();
    $url = URL::temporarySignedRoute('alerts.unsubscribe', now()->addWeek(), ['alert' => $alert->id]);
    $this->get($url)->assertOk()->assertSee('Stop emails');
    expect($alert->fresh()->is_enabled)->toBeTrue();
    $this->post($url.'bad')->assertForbidden();
    $this->post($url)->assertOk()->assertSee('Job alert paused');
    expect($alert->fresh()->is_enabled)->toBeFalse()->and(JobAlert::where('is_enabled', true)->count())->toBe(1);
});

test('verification and password reset use branded HTML and the correct account links', function () {
    $reset = (new ResetPassword('example-token'))->toMail($this->candidate);
    $verify = (new VerifyEmail)->toMail($this->candidate);
    foreach ([$reset, $verify] as $message) {
        expect((string) $message->render())->toContain('images/logo_white.png', 'Automotive careers', 'Car Business Jobs', 'background-color: #101d33', 'class="brand-logo" align="left"', 'padding: 26px 34px')
            ->not->toContain('DealerByNet', 'laravel.com');
    }
    expect((string) $reset->render())->toContain('app.carbizjobs.test/reset-password/example-token', 'Reset your password');
    expect((string) $verify->render())->toContain('app.carbizjobs.test/email/verify/', 'signature=', 'Verify your email');
});

test('candidate search text cannot insert links into branded email', function () {
    $alert = ($this->postAlert)();
    $alert->name = '[Untrusted](https://example.invalid)';
    $html = (string) (new JobAlertMatches($alert, [], '![text](https://example.invalid)'))->toMail($this->candidate)->render();
    expect($html)->toContain('[Untrusted]', '![text]', 'class="brand-logo" align="left"')->not->toContain('href="https://example.invalid', 'src="https://example.invalid');
});

test('inbox only saved searches do not send a digest and retain search filters', function () {
    $alert = ($this->postAlert)();
    $this->put(route('notifications.save'), ['channels' => ['matches' => ['inbox' => 1]]])->assertSessionHasNoErrors();
    $this->travel(3)->hours();
    JobListing::factory()->published()->create($this->pay);
    $this->travel(21)->hours();
    (new SendJobAlert($alert->id))->handle();
    Notification::assertNothingSent();
    expect($alert->refresh()->last_sent_at)->toBeNull();
    $notice = $this->candidate->inbox()->sole();
    expect($notice->mail_status)->toBeNull()->and($notice->topic)->toBe('matches');
    $this->post(route('notifications.open', $notice->id))->assertRedirect(route('jobs.index', $alert->filters));
});
