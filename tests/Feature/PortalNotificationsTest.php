<?php

use App\Actions\ReviewSubmission;
use App\Enums\ListingStatus;
use App\Enums\NoticeTopic;
use App\Jobs\DeliverNotice;
use App\Livewire\JobBoard;
use App\Models\Employer;
use App\Models\ExternalJob;
use App\Models\JobListing;
use App\Models\JobReport;
use App\Models\JobSource;
use App\Models\ListingView;
use App\Models\User;
use App\Notifications\PortalNotice;
use App\Services\NoticeCenter;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

beforeEach(function () {
    $this->freezeSecond();
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    Notification::fake();
    $this->admin = User::factory()->create()->assignRole('admin');
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->candidate = User::factory()->create()->assignRole('candidate');
    $this->company = Employer::factory()->for($this->owner)->active()->create();
    $this->remote = ['workplace' => 'remote', 'state_code' => null, 'zip_code' => null, 'city' => null];
    $this->job = JobListing::factory()->for($this->company)->published()->create($this->remote);
    $this->send = fn () => NoticeCenter::send($this->owner, NoticeTopic::Listings, 'Job approved', '[Inspect](https://example.invalid) <script>', 'employer.listings.show', [$this->job->id]);
});

test('company submission, job review and publication notify only the right verified recipients', function () {
    $unverified = User::factory()->unverified()->create()->assignRole('admin');
    $this->actingAs($this->owner)->post(route('employer.companies.store'), ['name' => 'Test Motors'])->assertRedirect();
    $company = Employer::whereName('Test Motors')->sole();
    $this->put(route('employer.companies.update', $company), ['name' => 'Test Motors', 'description' => 'Updated'])->assertRedirect();
    expect($this->admin->inbox()->sole()->topic)->toBe('company_queue');
    $this->actingAs($this->admin)->post(route('admin.companies.review', $company), ['action' => 'approve', 'version' => ReviewSubmission::version($company->fresh())])->assertSessionHasNoErrors();
    expect($this->owner->inbox()->sole()->topic)->toBe('companies');
    $draft = JobListing::factory()->for($this->company)->create($this->remote);
    $this->actingAs($this->owner)->post(route('employer.listings.submit', $draft))->assertRedirect();
    expect($this->admin->inbox()->count())->toBe(2);
    $this->actingAs($this->admin)->post(route('admin.listings.review', $draft), ['action' => 'publish', 'version' => ReviewSubmission::version($this->company->fresh(), $draft->fresh())])->assertSessionHasNoErrors();
    $this->actingAs($this->owner)->get(route('dashboard'))->assertOk()->assertSee('Job approved and published')->assertSee('3 unread');
    expect($this->candidate->notifications()->count())->toBe(0)->and($unverified->notifications()->count())->toBe(0);
    Notification::assertNothingSent();
});

test('inbox is private, accessible from the top bar, and supports read states', function () {
    ($this->send)();
    $item = $this->owner->inbox()->sole();
    $this->get(route('notifications.index'))->assertRedirect(route('login'));
    $this->actingAs($this->candidate)->post(route('notifications.open', $item->id))->assertNotFound();
    $this->patch(route('notifications.status', $item->id), ['read' => 1])->assertNotFound();
    $this->post(route('notifications.read-all'))->assertRedirect();
    expect($item->refresh()->read_at)->toBeNull();
    $this->actingAs($this->owner)->get(route('dashboard'))->assertOk()->assertSee('notification-bell')->assertSee('1 unread');
    $this->get(route('notifications.index'))->assertOk()->assertSee('Job approved')->assertSee('&lt;script&gt;', false);
    $this->post(route('notifications.open', $item->id), ['url' => 'https://example.invalid'])->assertRedirect(route('employer.listings.show', $this->job));
    expect($item->refresh()->read_at)->not->toBeNull();
    $this->patch(route('notifications.status', $item->id), ['read' => 0])->assertRedirect();
    $this->get(route('notifications.index', ['unread' => 1]))->assertSee('Job approved');
    $this->post(route('notifications.read-all'))->assertRedirect();
    $this->get(route('notifications.index', ['unread' => 1]))->assertSee('caught up');
    $this->owner->removeRole('employer');
    $this->get(route('notifications.index'))->assertDontSee('Job approved');
    $this->post(route('notifications.open', $item->id))->assertNotFound();
});

test('notification preferences are role scoped and email delivery rechecks opt outs', function () {
    $this->actingAs($this->owner)->get(route('notifications.preferences'))->assertOk()->assertSee('Job submissions')->assertDontSee('Partner feed failures');
    $this->put(route('notifications.save'), ['channels' => ['feeds' => ['mail' => 1]]])->assertSessionHasErrors('channels');
    $this->put(route('notifications.save'), ['channels' => ['listings' => ['mail' => 1]]])->assertSessionHasNoErrors();
    ($this->send)();
    $notice = $this->owner->notifications()->sole();
    expect($this->owner->inbox()->count())->toBe(0)->and($notice->mail_status)->toBe('pending');
    $this->put(route('notifications.save'), ['channels' => ['listings' => ['inbox' => 1]]])->assertSessionHasNoErrors();
    (new DeliverNotice($notice->id))->handle();
    ($this->send)();
    expect($notice->refresh()->mail_status)->toBe('skipped')->and($this->owner->inbox()->sole()->mail_status)->toBeNull();
    Notification::assertNothingSent();
});

test('pending mail is transactional, safe to retry and renders branded content', function () {
    Queue::fake();
    DB::beginTransaction();
    ($this->send)();
    DB::rollBack();
    $this->assertDatabaseCount('notifications', 0);
    ($this->send)();
    $this->artisan('notifications:deliver --dry-run')->expectsOutputToContain('1 messages')->assertSuccessful();
    Queue::assertNothingPushed();
    $this->artisan('notifications:deliver')->assertSuccessful();
    Queue::assertPushed(DeliverNotice::class, 1);
    $notice = $this->owner->inbox()->sole();
    $job = new DeliverNotice($notice->id);
    $job->handle();
    $job->handle();
    expect($notice->refresh()->mail_status)->toBe('sent');
    Notification::assertSentToTimes($this->owner, PortalNotice::class, 1);
    $message = Notification::sent($this->owner, PortalNotice::class)->sole()->toMail($this->owner);
    expect((string) $message->render())->toContain('logo_white.png', 'View details', route('notifications.preferences'), route('employer.listings.show', $this->job))
        ->not->toContain('href="https://example.invalid', '<script>');
    $this->owner->delete();
    $this->assertDatabaseCount('notifications', 0);
});

test('removed roles or unverified addresses suppress pending email', function () {
    ($this->send)();
    $this->owner->forceFill(['email_verified_at' => null])->save();
    (new DeliverNotice($this->owner->notifications()->sole()->id))->handle();
    NoticeCenter::admins(NoticeTopic::Reports, 'Reported', 'Review this report', 'admin.reports.index');
    $this->admin->removeRole('admin');
    (new DeliverNotice($this->admin->notifications()->sole()->id))->handle();
    Notification::assertNothingSent();
});

test('listing reminders run once per deadline and skip samples and closed jobs', function () {
    JobListing::factory()->for($this->company)->published()->create($this->remote + ['apply_url' => 'https://carbizjobs.invalid/sample']);
    $this->travel(23)->days();
    $this->artisan('notifications:remind --dry-run')->expectsOutputToContain('1 eligible')->assertSuccessful();
    $this->assertDatabaseCount('notifications', 0);
    foreach ([0, 6, 1] as $days) {
        $this->travel($days)->days();
        $this->artisan('notifications:remind')->expectsOutputToContain('1 new')->assertSuccessful();
        $this->artisan('notifications:remind')->expectsOutputToContain('0 new')->assertSuccessful();
    }
    expect($this->owner->inbox()->count())->toBe(3);
    $this->job->forceFill(['status' => 'archived'])->save();
    $this->artisan('notifications:remind')->expectsOutputToContain('0 new')->assertSuccessful();
});

test('owners can copy drafts and renew expired jobs only through moderation', function () {
    $job = $this->job;
    $copy = route('employer.listings.duplicate', $job);
    $renew = route('employer.listings.renew', $job);
    $this->actingAs($this->owner)->post($renew)->assertForbidden();
    $this->travel(31)->days();
    $other = User::factory()->create()->assignRole('employer');
    $this->actingAs($other)->post($renew)->assertForbidden();
    $this->post($copy)->assertForbidden();
    $this->actingAs($this->owner)->get(route('employer.listings.show', $job))->assertSee('Renew free')->assertSee('Duplicate as draft');
    $this->post($copy, ['status' => 'published', 'employer_id' => 999])->assertRedirect();
    $draft = JobListing::whereKeyNot($job->id)->sole();
    expect($draft->status)->toBe(ListingStatus::Draft)->and($draft->slug)->not->toBe($job->slug)
        ->and($draft->published_at)->toBeNull()->and($draft->employer_id)->toBe($job->employer_id)->and($draft->apply_url)->toBe($job->apply_url);
    $this->post($renew)->assertSessionHasNoErrors()->assertRedirect();
    $this->post($renew)->assertForbidden();
    expect($job->refresh()->status)->toBe(ListingStatus::Pending)->and($job->expires_at)->toBeNull();
    $this->get($job->publicUrl())->assertNotFound();
    $this->travel(1)->day();
    $this->actingAs($this->admin)->post(route('admin.listings.review', $job), ['version' => ReviewSubmission::version($this->company->fresh(), $job), 'action' => 'publish'])->assertSessionHasNoErrors();
    expect($job->refresh()->expires_at->eq(now()->addDays(30)))->toBeTrue();
    $this->assertDatabaseCount('job_orders', 0);
});

test('analytics count each viewer once and exclude owner, staff and bot previews', function () {
    $job = $this->job;
    $url = $job->publicUrl();
    $out = route('jobs.out', ['direct', $job->id]);
    $this->get($url, ['User-Agent' => 'Googlebot'])->assertOk();
    foreach ([$this->admin, $this->owner] as $user) {
        $this->actingAs($user)->get($url)->assertOk();
        $this->get($out)->assertRedirect();
    }
    $this->assertDatabaseCount('listing_views', 0);
    $this->assertDatabaseCount('job_clicks', 0);
    $this->actingAs($this->candidate);
    Livewire::test(JobBoard::class)->call('recordView', $job->id)->assertOk();
    $this->get($url)->assertOk();
    $this->get($out)->assertRedirect();
    $this->get($out)->assertRedirect();
    expect($job->views()->count())->toBe(1)->and($job->clicks()->count())->toBe(2);
    $job->views()->create(['visitor_id' => (string) Str::uuid()]);
    $this->actingAs($this->owner)->get(route('employer.listings.show', $job))->assertOk()->assertSee('50%');
    expect(ListingView::clickRate($job->loadCount('views')))->toBe(50.0);
});

test('visitors can report public jobs once per day and administrators triage without auto-hiding', function () {
    $url = route('jobs.report', ['direct', $this->job->id]);
    $this->get($url)->assertOk()->assertSee('Report a job');
    $this->withCookie(config('session.cookie'), session()->getId());
    $this->post($url, ['reason' => 'other'])->assertSessionHasErrors('details');
    $this->get($url)->assertSee('aria-invalid="true"', false)->assertDontSee('message error');
    foreach ([1, 2] as $i) {
        $this->post($url, ['reason' => 'broken', 'details' => 'Broken link'])->assertRedirect($this->job->publicUrl());
    }
    $this->get($this->job->publicUrl())->assertSeeInOrder(['portal-toast', 'Your report was sent', 'Dismiss notification'])
        ->assertDontSee('follow-message')->assertDontSee('Manage follows');
    $report = JobReport::sole();
    expect($this->admin->inbox()->sole()->topic)->toBe('reports')->and(JobListing::visible()->count())->toBe(1);
    $review = route('admin.reports.resolve', $report);
    $this->actingAs($this->candidate)->get(route('admin.reports.index'))->assertForbidden();
    $this->patch($review, ['resolution' => 'resolved'])->assertForbidden();
    $this->actingAs($this->admin)->get(route('admin.reports.index'))->assertOk()->assertSee('Broken link');
    $this->patch($review, ['resolution' => 'resolved'])->assertRedirect();
    $this->patch($review, ['resolution' => 'dismissed'])->assertRedirect();
    expect($report->refresh()->reviewed_by)->toBe($this->admin->id)->and($report->resolution)->toBe('resolved');
    $this->get(route('admin.reports.index', ['reviewed' => 1]))->assertSee('Resolved');
});

test('report dialogs validate and submit in place without a redirect or a second confirmation on reload', function () {
    $url = route('jobs.report', ['direct', $this->job->id]);
    foreach ([route('home'), route('jobs.index'), $this->job->publicUrl()] as $page) {
        $response = $this->get($page)->assertOk()->assertSee('data-report-job=', false)
            ->assertSee('href="'.$url.'"', false)->assertSee('aria-controls="job-report"', false);
        expect(substr_count($response->getContent(), 'id="job-report"'))->toBe(1);
    }

    $this->postJson($url, ['reason' => 'other'])->assertUnprocessable()->assertJsonValidationErrors('details');
    $this->assertDatabaseCount('job_reports', 0);
    $this->postJson($url, ['reason' => 'broken'])->assertOk()
        ->assertExactJson(['message' => 'Thank you. Your report was sent to our review team.'])
        ->assertSessionMissing('notice');
    $this->assertDatabaseCount('job_reports', 1);
    expect($this->admin->inbox()->sole()->topic)->toBe('reports');
});

test('reports recheck visibility and handle deleted partner listings', function () {
    $partner = ExternalJob::factory()->for(JobSource::factory()->create(['is_enabled' => true]), 'source')->create($this->remote + ['title' => 'Shop Manager']);
    $url = route('jobs.report', ['partner', $partner->id]);
    $this->get($partner->publicUrl())->assertSee('data-report-job=', false)->assertSee('href="'.$url.'"', false);
    $this->actingAs($this->candidate)->postJson($url, ['reason' => 'scam'])->assertOk()->assertJsonStructure(['message']);
    $partner->delete();
    $this->post($url, ['reason' => 'broken'])->assertNotFound();
    $this->actingAs($this->admin)->get(route('admin.reports.index'))->assertOk()->assertSee('Listing removed');
    $this->job->forceFill(['status' => 'draft'])->save();
    $this->post(route('jobs.report', ['direct', $this->job->id]), ['reason' => 'broken'])->assertNotFound();
});

test('withdrawn reviews suppress admin email and avoid dead links in the inbox', function () {
    $job = JobListing::factory()->for($this->company)->create($this->remote);
    $this->actingAs($this->owner)->post(route('employer.listings.submit', $job))->assertRedirect();
    $notice = $this->admin->inbox()->sole();
    $this->post(route('employer.listings.unpublish', $job))->assertRedirect();
    (new DeliverNotice($notice->id))->handle();
    expect($notice->refresh()->mail_status)->toBe('skipped');
    Notification::assertNothingSent();
    $this->actingAs($this->admin)->post(route('notifications.open', $notice->id))->assertRedirect(route('notifications.index'))->assertSessionHas('notice');
});
