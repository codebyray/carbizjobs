<?php

use App\Enums\LinkType;
use App\Enums\NoticeTopic;
use App\Jobs\DeliverNotice;
use App\Models\ApplicationSubmission;
use App\Models\Employer;
use App\Models\JobListing;
use App\Models\PipelineEntry;
use App\Models\PushDevice;
use App\Models\User;
use App\Notifications\PortalNotice;
use Carbon\CarbonImmutable;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Notification::fake();
    $this->travelTo(CarbonImmutable::parse('2027-01-11 14:00:00', 'UTC'));
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->company = Employer::factory()->active()->for($this->owner)->create();
    $this->job = JobListing::factory()->published()->for($this->company)->create([
        'workplace' => 'remote', 'city' => null, 'zip_code' => null, 'state_code' => null, 'link_type' => LinkType::OnSite,
    ]);
    $this->apply = function (array $extra = []) {
        $candidate = User::factory()->create()->assignRole('candidate');

        return ApplicationSubmission::forceCreate($extra + [
            'job_listing_id' => $this->job->id, 'owner_id' => $this->owner->id, 'user_id' => $candidate->id,
            'job_title' => $this->job->title, 'company_name' => $this->company->name, 'created_at' => now()->subDays(3),
            'applicant' => ['name' => 'Private Name', 'email' => $candidate->email],
        ]);
    };
    $this->enable = function (User $user, array $preferences) {
        $this->actingAs($user)->put(route('notifications.save'), ['channels' => $preferences])->assertSessionHasNoErrors();
    };
    $this->assign = function ($entry) {
        $recruiter = User::factory()->create()->assignRole('employer');
        $this->company->hiringMembers()->forceCreate(['owner_id' => $this->owner->id, 'user_id' => $recruiter->id,
            'role' => 'recruiter', 'accepted_at' => now(), 'expires_at' => now()->addDay()]);
        $card = PipelineEntry::forceCreate(['application_submission_id' => $entry->id, 'user_id' => $this->owner->id,
            'employer_id' => $this->company->id, 'job_listing_id' => $this->job->id, 'stage' => 'contacted']);
        $card->assignRecruiter($recruiter, $this->owner);

        return [$card, $recruiter];
    };
    $this->daily = 'recruiting:remind-applicants';
    $this->weekly = $this->daily.' --weekly';
});

test('Quick Apply reminders are opt-in by channel and never change the application or contact a candidate', function () {
    $entry = ($this->apply)();
    $this->actingAs($this->owner)->get(route('employer.actions.index'))->assertSee('#topic-applicant_reminder');
    $this->get(route('notifications.preferences'))->assertSee(NoticeTopic::RecruitingEscalation->label());
    $this->actingAs($entry->candidate)->get(route('notifications.preferences'))->assertDontSee(NoticeTopic::ApplicantReminder->label());
    $this->artisan($this->daily)->expectsOutput('0 new recruiting notices.')->assertSuccessful();
    $this->artisan($this->weekly)->expectsOutput('0 new recruiting notices.')->assertSuccessful();
    ($this->enable)($this->owner, ['applicant_reminder' => ['inbox' => 1]]);
    $this->artisan($this->daily.' --dry-run')->expectsOutput('1 eligible recruiting notices.')->assertSuccessful();
    expect($this->owner->notifications()->count())->toBe(0);
    $this->artisan($this->daily)->expectsOutput('1 new recruiting notices.')->assertSuccessful();
    $this->artisan($this->daily)->expectsOutput('0 new recruiting notices.')->assertSuccessful();
    $this->artisan($this->daily.' --dry-run')->expectsOutput('0 eligible recruiting notices.')->assertSuccessful();
    $notice = $this->owner->notifications()->sole();
    expect((bool) $notice->inbox)->toBeTrue()
        ->and($notice->mail_status)->toBeNull()
        ->and($notice->data['parameters'])->toBe(['application' => $entry->id])
        ->and(json_encode($notice->data))->not->toContain('Private Name', $entry->candidate->email)
        ->and($entry->fresh()->status())->toBe('Submitted')
        ->and($entry->candidate->notifications()->count())->toBe(0);
    Notification::assertNothingSent();
});

test('personal targets use the original submission and reset only when a candidate answers a question', function () {
    $entry = ($this->apply)();
    $this->owner->forceFill(['recruiting_deadlines' => ['review' => 4, 'response' => 6]])->save();
    ($this->enable)($this->owner, ['applicant_reminder' => ['mail' => 1]]);
    $this->artisan($this->daily)->expectsOutput('0 new recruiting notices.');
    $this->travel(1)->day();
    $this->artisan($this->daily)->expectsOutput('1 new recruiting notices.');
    $review = $this->owner->notifications()->sole();
    expect((bool) $review->inbox)->toBeFalse();
    $entry->forceFill(['reviewed_at' => now()])->save();
    (new DeliverNotice($review->id))->handle();
    expect($review->fresh()->mail_status)->toBe('skipped');
    $this->travel(2)->days();
    $this->artisan($this->daily)->expectsOutput('1 new recruiting notices.');
    $first = $this->owner->notifications()->where('mail_status', 'pending')->sole();
    (new DeliverNotice($first->id))->handle();
    expect($first->fresh()->mail_status)->toBe('sent');
    $question = $entry->communications()->forceCreate(['kind' => 'question', 'body' => 'Private question']);
    $this->travel(7)->days();
    $this->artisan($this->daily)->expectsOutput('0 new recruiting notices.');
    $question->forceFill(['answer' => 'Private reply', 'answered_at' => now()])->save();
    $this->artisan($this->daily)->expectsOutput('0 new recruiting notices.');
    $this->travel(6)->days();
    $this->artisan($this->daily)->expectsOutput('1 new recruiting notices.');
    $reply = $this->owner->notifications()->where('mail_status', 'pending')->sole();
    expect(json_encode($reply->data))->not->toContain('Private reply', 'Private question');
    $entry->communications()->forceCreate(['kind' => 'consideration', 'body' => 'Thank you']);
    (new DeliverNotice($reply->id))->handle();
    expect($reply->fresh()->mail_status)->toBe('skipped');
});

test('assigned shared reviews use recruiter deadlines and escalate once to the owner after a grace day', function () {
    $entry = ($this->apply)(['share_with_recruiter' => true]);
    [$card, $recruiter] = ($this->assign)($entry);
    $recruiter->forceFill(['recruiting_deadlines' => ['review' => 4]])->save();
    ($this->enable)($this->owner, ['applicant_reminder' => ['inbox' => 1], 'recruiting_escalation' => ['mail' => 1]]);
    ($this->enable)($recruiter, ['applicant_reminder' => ['mail' => 1]]);
    $this->artisan($this->daily)->expectsOutput('0 new recruiting notices.');
    $this->travel(1)->day();
    $this->artisan($this->daily)->expectsOutput('1 new recruiting notices.');
    $review = $recruiter->notifications()->sole();
    $this->travel(1)->day();
    $this->artisan($this->daily)->expectsOutput('2 new recruiting notices.');
    $this->artisan($this->daily)->expectsOutput('0 new recruiting notices.');
    $alert = $this->owner->notifications()->where('topic', 'recruiting_escalation')->sole();
    expect($alert->topic)->toBe('recruiting_escalation');
    $card->assignRecruiter(null, $this->owner);
    foreach ([$alert, $review] as $notice) {
        (new DeliverNotice($notice->id))->handle();
        expect($notice->fresh()->mail_status)->toBe('skipped');
    }
    $this->artisan($this->daily)->expectsOutput('0 new recruiting notices.');
    expect($this->owner->notifications()->where('topic', 'applicant_reminder')->sole()->data['title'])->toBe('Applicant awaiting a response');
});

test('late assignments have a full grace period even if the recruiter does not subscribe', function () {
    $entry = ($this->apply)(['created_at' => now()->subDays(15), 'share_with_recruiter' => true]);
    ($this->assign)($entry);
    ($this->enable)($this->owner, ['recruiting_escalation' => ['mail' => 1]]);
    $this->travel(23)->hours();
    $this->artisan($this->daily)->expectsOutput('0 new recruiting notices.');
    $this->travel(1)->hour();
    $this->artisan($this->daily)->expectsOutput('1 new recruiting notices.');
    $entry->forceFill(['withdrawn_at' => now()])->save();
    $notice = $this->owner->notifications()->sole();
    (new DeliverNotice($notice->id))->handle();
    expect($notice->fresh()->mail_status)->toBe('skipped');
});

test('private submissions never prompt recruiters or generate escalations and closed cases are excluded', function () {
    $entry = ($this->apply)();
    [, $recruiter] = ($this->assign)($entry);
    ($this->enable)($recruiter, ['applicant_reminder' => ['inbox' => 1], 'recruiting_digest' => ['mail' => 1]]);
    ($this->enable)($this->owner, ['recruiting_escalation' => ['inbox' => 1]]);
    $this->travel(3)->days();
    $this->artisan($this->daily)->expectsOutput('0 new recruiting notices.');
    $this->artisan($this->weekly)->expectsOutput('0 new recruiting notices.');
    $entry->forceFill(['reviewed_at' => now(), 'rejected_at' => now()])->save();
    ($this->apply)(['hired_at' => now()]);
    ($this->apply)(['withdrawn_at' => now()]);
    ($this->apply)(['invited_at' => now(), 'reviewed_at' => now()]);
    ($this->enable)($this->owner, ['applicant_reminder' => ['inbox' => 1], 'recruiting_digest' => ['mail' => 1]]);
    $this->artisan($this->daily)->expectsOutput('0 new recruiting notices.');
    $this->artisan($this->weekly)->expectsOutput('0 new recruiting notices.');
});

test('owners retain the response clock when an assigned recruiter has a longer review target', function () {
    $entry = ($this->apply)(['share_with_recruiter' => true, 'created_at' => now()->subDays(5)]);
    [, $recruiter] = ($this->assign)($entry);
    $recruiter->forceFill(['recruiting_deadlines' => ['review' => 12]])->save();
    ($this->enable)($this->owner, ['applicant_reminder' => ['mail' => 1, 'inbox' => 1], 'recruiting_escalation' => ['inbox' => 1]]);
    $this->artisan($this->daily)->expectsOutput('1 new recruiting notices.');
    $notice = $this->owner->notifications()->sole();
    expect($notice->topic)->toBe('applicant_reminder')
        ->and(PushDevice::choices($this->owner->fresh()))->toHaveKeys(['applicant_reminder', 'recruiting_escalation']);
    $this->post(route('notifications.open', $notice->id))
        ->assertRedirect(route('employer.applicants.index', ['application' => $entry->id]));
    ($this->enable)($this->owner, []);
    (new DeliverNotice($notice->id))->handle();
    expect($notice->fresh()->mail_status)->toBe('skipped')
        ->and(PushDevice::choices($this->owner->fresh()))->not->toHaveKey('applicant_reminder');
    $entry->forceFill(['withdrawn_at' => now()])->save();
    $this->post(route('notifications.open', $notice->id))->assertRedirect(route('notifications.index'));
});

test('access to a shared application ends before pending recruiter mail can disclose it', function () {
    $entry = ($this->apply)(['share_with_recruiter' => true]);
    [, $recruiter] = ($this->assign)($entry);
    ($this->enable)($recruiter, ['applicant_reminder' => ['mail' => 1], 'recruiting_digest' => ['mail' => 1]]);
    $this->artisan($this->daily)->expectsOutput('1 new recruiting notices.');
    $this->artisan($this->weekly)->expectsOutput('1 new recruiting notices.');
    $entry->forceFill(['share_with_recruiter' => false])->save();
    foreach ($recruiter->notifications as $notice) {
        (new DeliverNotice($notice->id))->handle();
        expect($notice->fresh()->mail_status)->toBe('skipped');
    }
    Notification::assertNothingSent();
});

test('weekly summaries refresh aggregate counts at delivery and skip stale or empty weeks', function () {
    $entry = ($this->apply)();
    $second = ($this->apply)(['reviewed_at' => now()]);
    ($this->enable)($this->owner, ['recruiting_digest' => ['mail' => 1, 'inbox' => 1]]);
    $this->artisan($this->weekly.' --dry-run')->expectsOutput('1 eligible recruiting notices.');
    $this->artisan($this->weekly)->expectsOutput('1 new recruiting notices.');
    $this->artisan($this->weekly)->expectsOutput('0 new recruiting notices.');
    $notice = $this->owner->notifications()->sole();
    expect($notice->data['message'])->toContain('2 outstanding', '1 overdue', 'Reviews: 1', 'Responses: 1');
    $second->forceFill(['withdrawn_at' => now()])->save();
    (new DeliverNotice($notice->id))->handle();
    Notification::assertSentTo($this->owner, PortalNotice::class, fn ($n) => str_contains($n->details['message'], '1 outstanding'));
    $this->travel(7)->days();
    $this->artisan($this->weekly)->expectsOutput('1 new recruiting notices.');
    $stale = $this->owner->notifications()->where('mail_status', 'pending')->sole();
    $this->travel(7)->days();
    (new DeliverNotice($stale->id))->handle();
    expect($stale->fresh()->mail_status)->toBe('skipped');
    $this->artisan($this->weekly)->expectsOutput('1 new recruiting notices.');
    $empty = $this->owner->notifications()->where('mail_status', 'pending')->sole();
    $entry->forceFill(['withdrawn_at' => now()])->save();
    (new DeliverNotice($empty->id))->handle();
    expect($empty->fresh()->mail_status)->toBe('skipped');
});
