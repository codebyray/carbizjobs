<?php

use App\Enums\EmployerStatus;
use App\Jobs\SendJobAlert;
use App\Models\Employer;
use App\Models\JobAlert;
use App\Models\JobListing;
use App\Models\State;
use App\Models\User;
use App\Models\ZipCode;
use App\Notifications\JobAlertMatches;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\URL;

beforeEach(function () {
    $this->freezeSecond();
    $this->seed([JobTaxonomySeeder::class, RolesAndPermissionsSeeder::class]);
    State::insert(['code' => 'CA', 'name' => 'California']);
    ZipCode::insert(['code' => '92555', 'state_code' => 'CA', 'city' => 'Moreno Valley', 'aliases' => '[]']);
    $this->candidate = User::factory()->create()->assignRole('candidate');
    $this->company = Employer::factory()->active()->create(['name' => 'West Coast Motors']);
    $this->opening = JobListing::factory()->published()->for($this->company)->create(['title' => 'Parts Manager', 'published_at' => now()->subDay()]);
    $this->url = route('candidate.following.store', $this->company);
    $this->index = route('candidate.following.index');
    $this->follow = function () {
        $this->actingAs($this->candidate)->put($this->url, ['from' => 'profile'])->assertRedirect($this->company->publicUrl());

        return $this->candidate->employerFollows()->sole();
    };
    Notification::fake();
});

test('only verified candidates can follow publicly hiring companies and manage their own follows', function () {
    $this->get($this->url)->assertRedirect(route('login'));
    $this->put($this->url)->assertRedirect(route('login'));
    foreach (['employer', 'admin'] as $role) {
        $this->actingAs(User::factory()->create()->assignRole($role))->put($this->url)->assertForbidden();
        $this->get($this->index)->assertForbidden();
    }
    $this->actingAs(User::factory()->unverified()->create()->assignRole('candidate'))->put($this->url)->assertRedirect(route('verification.notice'));
    $alert = ($this->follow)();
    $this->put($this->url, ['from' => 'directory', 'q' => 'Parts', 'sort' => 'newest', 'url' => 'https://example.com'])
        ->assertRedirect(route('companies.index', ['q' => 'Parts', 'sort' => 'newest']).'#company-'.$this->company->id);
    expect($this->candidate->employerFollows()->count())->toBe(1)
        ->and($this->candidate->jobAlerts()->count())->toBe(0)
        ->and($alert->frequency)->toBe('weekly')->and($alert->next_check_at->eq(now()->addWeek()))->toBeTrue();
    $this->get(route('candidate.alerts.edit', $alert))->assertNotFound();
    $this->delete(route('candidate.alerts.delete', $alert))->assertNotFound();
    $this->get($this->index)->assertOk()->assertSee('West Coast Motors')->assertSee('1 open job');
    $this->get(route('dashboard'))->assertOk()->assertSee('West Coast Motors');
    $this->get(route('companies.index'))->assertSee('Unfollow West Coast Motors');
    $this->get($this->company->publicUrl())->assertSee('Unfollow West Coast Motors');
    $this->get($this->opening->publicUrl())->assertSee('Unfollow West Coast Motors');
    $this->get(route('notifications.preferences'))->assertSee('New jobs at followed employers');
    $this->patch($this->url, ['frequency' => 'hourly'])->assertSessionHasErrors('frequency');
    $this->actingAs(User::factory()->create()->assignRole('candidate'));
    $this->get($this->index)->assertDontSee('West Coast Motors');
    $this->patch($this->url, ['frequency' => 'daily'])->assertNotFound();
    $this->delete($this->url)->assertNotFound();
    $this->actingAs($this->candidate)->delete($this->url, ['from' => 'listing', 'job' => $this->opening->id])->assertRedirect($this->opening->publicUrl());
    $this->assertDatabaseCount('job_alerts', 0);
});

test('public follow and unfollow actions show a single dismissible toast with a management link', function (string $from) {
    $this->actingAs($this->candidate);
    $url = match ($from) {
        'directory' => route('companies.index'),
        'profile' => $this->company->publicUrl(),
        'listing' => $this->opening->publicUrl(),
    };
    $data = ['from' => $from, 'job' => $this->opening->id];
    foreach (['put' => 'Following West Coast Motors.', 'delete' => 'Employer unfollowed.'] as $method => $message) {
        $this->{$method}($this->url, $data)->assertRedirect();
        $this->get($url)->assertOk()->assertDontSee('follow-message')
            ->assertSeeInOrder(['portal-toast', $message, $this->index, 'Manage follows', 'Dismiss notification'])
            ->assertSeeTextInOrder([$message, 'Manage follows']);
        $this->get($url)->assertDontSee($message)->assertDontSee('Manage follows');
    }
})->with(['directory', 'profile', 'listing']);

test('a confidential job cannot reveal an employer or allow a new follow', function () {
    $this->actingAs($this->candidate);
    $this->opening->update(['is_confidential' => true]);
    $this->get($this->opening->publicUrl())->assertOk()->assertDontSee('West Coast Motors')->assertDontSee($this->url)->assertDontSee('Follow employer');
    $this->put($this->url)->assertNotFound();
    $this->opening->update(['is_confidential' => false]);
    ($this->follow)();
    $this->company->forceFill(['name' => 'Unapproved new name', 'status' => EmployerStatus::Suspended])->save();
    $this->get($this->index)->assertSee('No public openings')->assertDontSee('Unapproved new name')->assertDontSee($this->company->publicUrl());
    $this->travel(8)->days();
    (new SendJobAlert(JobAlert::sole()->id))->handle();
    Notification::assertNothingSent();
    $this->delete($this->url)->assertRedirect($this->index);
    $this->put($this->url)->assertNotFound();
});

test('daily employer digest and inbox contain only fresh public jobs and signed unsubscribe pauses just this follow', function () {
    $alert = ($this->follow)();
    $this->patch($this->url, ['frequency' => 'daily'])->assertSessionHasNoErrors();
    expect($alert->refresh()->next_check_at->eq(now()->addDay()))->toBeTrue();
    $this->travel(1)->hour();
    $listing = JobListing::factory()->published()->for($this->company);
    $job = $listing->create(['title' => 'Parts Advisor']);
    $listing->create(['title' => 'Private Manager', 'is_confidential' => true]);
    $listing->create(['title' => 'Stale Manager', 'expires_at' => now()->addHour()]);
    $listing->create(['title' => 'Demo Manager', 'apply_url' => 'https://carbizjobs.invalid/demo']);
    JobListing::factory()->published()->create(['title' => 'Other employer']);
    $this->travel(23)->hours();
    Queue::fake();
    $this->artisan('jobs:alerts --dry-run')->expectsOutputToContain('1 alerts due');
    Queue::assertNothingPushed();
    $this->artisan('jobs:alerts')->assertSuccessful();
    Queue::assertPushed(SendJobAlert::class, fn ($queued) => $queued->alertId === $alert->id);
    $worker = new SendJobAlert($alert->id);
    $worker->handle();
    $worker->handle();
    Notification::assertSentToTimes($this->candidate, JobAlertMatches::class, 1);
    Notification::assertSentTo($this->candidate, JobAlertMatches::class, function ($mail) use ($job) {
        expect(array_column($mail->matches, 'title'))->toBe(['Parts Advisor']);
        $html = (string) $mail->toMail($this->candidate)->render();
        expect($html)->toContain('West Coast Motors', $job->publicUrl(), $this->company->publicUrl(), 'Pause updates for this employer', 'logo_white.png')
            ->not->toContain('Private Manager', $job->apply_url);

        return true;
    });
    $notice = $this->candidate->inbox()->sole();
    expect($notice->topic)->toBe('following')->and($notice->mail_status)->toBeNull();
    $this->post(route('notifications.open', $notice->id))->assertRedirect($this->company->publicUrl());
    $url = URL::temporarySignedRoute('alerts.unsubscribe', now()->addDay(), ['alert' => $alert->id]);
    $this->get($url)->assertSee('Pause updates for this employer');
    expect($alert->refresh()->is_enabled)->toBeTrue();
    $this->post($url)->assertSee('Employer updates paused');
    expect($alert->refresh()->next_check_at)->toBeNull();
    $this->assertDatabaseCount('job_alerts', 1);
});

test('a search and follow never repeat the same publication on the same channel', function (bool $followFirst) {
    $follow = ($this->follow)();
    $this->post(route('candidate.alerts.store'), ['name' => 'Tech', 'q' => 'Technician', 'frequency' => 'weekly'])->assertSessionHasNoErrors();
    $search = $this->candidate->jobAlerts()->sole();
    $this->travel(1)->hour();
    JobListing::factory()->published()->for($this->company)->create();
    $this->travel(7)->days();
    foreach ($followFirst ? [$follow, $search] : [$search, $follow] as $alert) {
        (new SendJobAlert($alert->id))->handle();
    }
    Notification::assertSentToTimes($this->candidate, JobAlertMatches::class, 1);
    expect($this->candidate->inbox()->sole()->topic)->toBe($followFirst ? 'following' : 'matches');
    $this->assertDatabaseCount('job_alert_deliveries', 2);
})->with([true, false]);

test('inbox and email preferences work independently across overlapping searches', function () {
    $follow = ($this->follow)();
    $this->post(route('candidate.alerts.store'), ['name' => 'All jobs', 'frequency' => 'daily']);
    $this->put(route('notifications.save'), ['channels' => ['matches' => ['mail' => 1], 'following' => ['inbox' => 1]]])->assertSessionHasNoErrors();
    $this->travel(2)->hours();
    JobListing::factory()->published()->for($this->company)->create();
    $this->travel(1)->day();
    (new SendJobAlert($this->candidate->jobAlerts()->sole()->id))->handle();
    $this->travel(6)->days();
    (new SendJobAlert($follow->id))->handle();
    Notification::assertSentToTimes($this->candidate, JobAlertMatches::class, 1);
    expect($this->candidate->inbox()->sole()->topic)->toBe('following')->and($follow->refresh()->last_sent_at)->toBeNull();
});

test('paused and deleted follows suppress queued deliveries and resume skips the paused period', function () {
    $alert = ($this->follow)();
    $worker = new SendJobAlert($alert->id);
    $this->patch($this->url, ['frequency' => 'paused']);
    $this->travel(1)->hour();
    JobListing::factory()->published()->for($this->company)->create();
    $this->travel(7)->days();
    $worker->handle();
    $this->patch($this->url, ['frequency' => 'daily']);
    $this->travel(1)->day();
    $worker->handle();
    $this->travel(1)->hour();
    JobListing::factory()->published()->for($this->company)->create();
    $this->travel(1)->day();
    $this->delete($this->url);
    $worker->handle();
    Notification::assertNothingSent();
    expect($this->candidate->inbox()->count())->toBe(0);
});

test('job pages share board navigation, keep outbound tracking and never apply from a sample', function () {
    $this->get($this->opening->publicUrl())->assertOk()->assertSee('aria-label="Main"', false)
        ->assertSee('Departments')->assertSee('Toggle navigation')->assertSee('Post a job')
        ->assertSee('Job overview')->assertSee('Apply now')->assertSee(route('jobs.out', ['direct', $this->opening->id]))
        ->assertSee('Report this job')->assertDontSee($this->opening->apply_url);
    $this->opening->forceFill(['apply_url' => 'https://carbizjobs.invalid/demo'])->save();
    $this->get($this->opening->publicUrl())->assertSee('Applications are disabled')->assertDontSee('Apply now');
    $this->assertDatabaseCount('job_clicks', 0);
});

test('a muted follow advances its window and picks up a job on the next boundary just once', function () {
    $alert = ($this->follow)();
    $this->put(route('notifications.save'), ['channels' => []])->assertSessionHasNoErrors();
    $this->travel(1)->day();
    JobListing::factory()->published()->for($this->company)->create(['title' => 'While muted']);
    $this->travel(6)->days();
    $worker = new SendJobAlert($alert->id);
    $worker->handle();
    Notification::assertNothingSent();
    expect($this->candidate->inbox()->count())->toBe(0);
    $this->put(route('notifications.save'), ['channels' => ['following' => ['mail' => 1]]]);
    JobListing::factory()->published()->for($this->company)->create(['title' => 'At the boundary']);
    $this->travel(7)->days();
    $worker->handle();
    $this->travel(7)->days();
    $worker->handle();
    Notification::assertSentToTimes($this->candidate, JobAlertMatches::class, 1);
    Notification::assertSentTo($this->candidate, JobAlertMatches::class, fn ($mail) => array_column($mail->matches, 'title') === ['At the boundary']);
    expect($this->candidate->inbox()->count())->toBe(0);
});
