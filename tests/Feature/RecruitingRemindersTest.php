<?php

use App\Jobs\DeliverNotice;
use App\Models\CandidateProfile;
use App\Models\ContactRequest;
use App\Models\Employer;
use App\Models\Interview;
use App\Models\JobListing;
use App\Models\PipelineEntry;
use App\Models\User;
use App\Notifications\PortalNotice;
use App\Services\RecruitingReminders;
use Carbon\CarbonImmutable;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-04 14:00:00', 'UTC'));
    Notification::fake();
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->company = Employer::factory()->active()->for($this->owner)->create(['name' => 'Summit Motors']);
    $this->candidate = User::factory()->create()->assignRole('candidate');
    $this->profile = CandidateProfile::forceCreate([
        'user_id' => $this->candidate->id, 'handle' => 'sam-hill', 'display_name' => 'Sam Hill', 'headline' => 'Mechanic',
        'skills' => 'Diesel', 'visibility' => 'employers', 'intro' => 'Experienced mechanic',
    ]);
    $this->contact = ContactRequest::forceCreate([
        'candidate_profile_id' => $this->profile->id, 'employer_id' => $this->company->id, 'sender_id' => $this->owner->id,
        'status' => 'accepted', 'responded_at' => now(), 'introduction' => 'Introduction',
    ]);
    $this->position = function ($company, $profile) {
        $job = JobListing::factory()->published()->for($company)->create(['title' => 'Service Advisor', 'workplace' => 'remote', 'city' => null, 'state_code' => null, 'zip_code' => null]);

        return PipelineEntry::forceCreate(['job_listing_id' => $job->id, 'employer_id' => $company->id, 'user_id' => $company->user_id, 'candidate_profile_id' => $profile->id, 'stage' => 'interested']);
    };
    $this->card = ($this->position)($this->company, $this->profile);
    $this->card->record(note: 'Private internal note');
    $this->schedule = route('interviews.store', $this->card);
    $this->index = route('interviews.index');
    $this->data = ['contact' => $this->contact->id, 'timezone' => 'America/Denver', 'format' => 'video', 'location' => 'https://meet.example.com/secret', 'duration' => 45, 'slots' => ['2027-01-07T10:00', '2027-01-06T08:00', '']];
    $this->pipeline = route('employer.pipeline.index');
    $this->detail = route('employer.pipeline.show', $this->card);
    $this->follow = route('employer.pipeline.follow-up', $this->card);
    $this->date = fn ($date, $revision = 1) => $this->actingAs($this->owner)->patchJson($this->follow, ['revision' => $revision, 'action' => 'schedule', 'follow_up_on' => $date]);
    $this->runReminders = fn () => app(RecruitingReminders::class)->run();
    $this->at = fn ($time) => $this->travelTo(CarbonImmutable::parse($time, 'UTC'));
    $this->invite = function ($confirm = false) {
        $this->actingAs($this->owner)->postJson($this->schedule, $this->data)->assertRedirect();
        $this->meeting = Interview::sole();
        $this->url = route('interviews.show', $this->meeting);
        if ($confirm) {
            $this->actingAs($this->candidate)->patchJson($this->url, ['action' => 'confirm', 'revision' => 1, 'slot' => 0])->assertRedirect();
        }
    };
});

test('confirmed interview reminders run once per window, skip dry runs and recheck delayed delivery', function () {
    ($this->invite)(true);
    ($this->at)('2027-01-05 14:59');
    expect(($this->runReminders)())->toBe(0);
    ($this->at)('2027-01-05 15:00');
    $this->artisan('recruiting:remind --dry-run')->expectsOutput('1 due records.')->assertSuccessful();
    expect($this->meeting->refresh()->day_reminded_at)->toBeNull();
    $this->artisan('recruiting:remind')->expectsOutput('2 new reminders.')->assertSuccessful();
    expect(($this->runReminders)())->toBe(0)->and($this->meeting->refresh()->revision)->toBe(2);
    $day = $this->candidate->notifications()->where('topic', 'interview_day')->sole();
    expect(json_encode($day->data))->not->toContain('secret', 'Sam Hill', 'Summit', 'Private internal note')->toContain('8:00 AM MST');
    (new DeliverNotice($day->id))->handle();
    Notification::assertSentTo($this->candidate, PortalNotice::class, fn ($n) => $n->toMail($this->candidate)->actionUrl === $this->url);
    ($this->at)('2027-01-06 14:00');
    expect(($this->runReminders)())->toBe(2)->and(($this->runReminders)())->toBe(0);
    $old = $this->owner->notifications()->where('topic', 'interview_day')->sole();
    (new DeliverNotice($old->id))->handle();
    expect($old->refresh()->mail_status)->toBe('skipped');
    $this->actingAs($this->owner)->post(route('notifications.open', $old))->assertRedirect($this->url);
    $hour = $this->candidate->notifications()->where('topic', 'interview_hour')->sole();
    ($this->at)('2027-01-06 15:00');
    (new DeliverNotice($hour->id))->handle();
    expect($hour->refresh()->mail_status)->toBe('skipped');
});

test('an unanswered offer prompts both sides, a new time request prompts only the employer and cancellation stops mail', function () {
    ($this->invite)();
    $sent = $this->meeting->updated_at;
    $this->travel(24)->hours();
    expect(($this->runReminders)())->toBe(2)->and(($this->runReminders)())->toBe(0)
        ->and($this->meeting->refresh()->updated_at->equalTo($sent))->toBeTrue();
    $offer = $this->candidate->notifications()->where('topic', 'interview_response')->sole();
    $this->actingAs($this->candidate)->patchJson($this->url, ['action' => 'request', 'revision' => 1])->assertRedirect();
    (new DeliverNotice($offer->id))->handle();
    expect($offer->refresh()->mail_status)->toBe('skipped');
    $this->travel(24)->hours();
    expect(($this->runReminders)())->toBe(1)->and($this->candidate->notifications()->where('topic', 'interview_response')->count())->toBe(1);
    $latest = $this->owner->notifications()->where('topic', 'interview_response')->latest('id')->first();
    expect($latest->data['title'])->toBe('New times requested');
    $this->actingAs($this->owner)->patchJson($this->url, ['action' => 'cancel', 'revision' => 2])->assertRedirect();
    (new DeliverNotice($latest->id))->handle();
    expect($latest->refresh()->mail_status)->toBe('skipped');
});

test('a replacement proposal keeps the original booking reminders until a new time is accepted', function () {
    ($this->invite)(true);
    ($this->at)('2027-01-05 15:00');
    expect(($this->runReminders)())->toBe(2);
    $this->actingAs($this->owner)->patchJson($this->url, ['action' => 'offer', 'revision' => 2, 'slots' => ['2027-01-09T08:00']])->assertRedirect();
    expect(($this->runReminders)())->toBe(0);
    ($this->at)('2027-01-06 14:00');
    expect(($this->runReminders)())->toBe(2);
    $notice = $this->owner->notifications()->where('topic', 'interview_hour')->sole();
    $this->actingAs($this->candidate)->patchJson($this->url, ['action' => 'confirm', 'revision' => 3, 'slot' => 0])->assertRedirect();
    (new DeliverNotice($notice->id))->handle();
    expect($notice->refresh()->mail_status)->toBe('skipped');
    ($this->at)('2027-01-08 15:00');
    expect(($this->runReminders)())->toBe(2);
    ($this->at)('2027-01-09 14:00');
    expect(($this->runReminders)())->toBe(2);
});

test('muted windows and blocked contacts cannot leak interview information', function () {
    ($this->invite)(true);
    $this->actingAs($this->candidate)->get(route('notifications.preferences'))->assertSee('interview_day')->assertDontSee('recruiting_follow_up');
    $this->put(route('notifications.save'), ['channels' => ['interview_day' => ['inbox' => true], 'interview_hour' => ['mail' => true]]])->assertRedirect();
    $this->owner->forceFill(['notification_preferences' => ['interviews' => ['mail' => false, 'inbox' => false]]])->save();
    ($this->at)('2027-01-05 15:00');
    expect(($this->runReminders)())->toBe(1)->and($this->candidate->inbox()->where('topic', 'interview_day')->sole()->mail_status)->toBeNull();
    $this->owner->forceFill(['notification_preferences' => []])->save();
    expect(($this->runReminders)())->toBe(0);
    ($this->at)('2027-01-06 14:00');
    expect(($this->runReminders)())->toBe(2);
    $notice = $this->candidate->notifications()->where('topic', 'interview_hour')->sole();
    expect((bool) $notice->inbox)->toBeFalse();
    $this->contact->forceFill(['status' => 'blocked'])->save();
    (new DeliverNotice($notice->id))->handle();
    expect($notice->refresh()->mail_status)->toBe('skipped');
});

test('recruiting dates appear on the dashboard, open the right card and remind only its owner at nine Eastern and once overdue', function () {
    ($this->date)('2027-01-05')->assertOk();
    $this->get($this->detail)->assertSee('Follow-up scheduled')->assertSee('Mark complete');
    $this->get($this->pipeline.'?follow=scheduled')->assertSee($this->detail);
    $this->get($this->pipeline.'?follow=due')->assertDontSee($this->detail);
    ($this->at)('2027-01-05 13:59');
    expect(($this->runReminders)())->toBe(0);
    $this->get(route('dashboard'))->assertOk()->assertSee('1 recruiting follow-up due');
    $this->get($this->pipeline.'?follow=due&view=list')->assertSee('Due today');
    ($this->at)('2027-01-05 14:00');
    expect(($this->runReminders)())->toBe(1)->and(($this->runReminders)())->toBe(0);
    $day = $this->owner->inbox()->where('topic', 'recruiting_follow_up')->sole();
    $link = route('employer.pipeline.index', ['entry' => $this->card->id]);
    $this->post(route('notifications.open', $day))->assertRedirect($link);
    $this->get($link)->assertOk()->assertSee('data-open-entry="'.$this->detail.'"', false);
    expect(json_encode($day->data))->not->toContain('Sam Hill', 'Private internal note', 'Summit');
    $this->travel(1)->day();
    expect(($this->runReminders)())->toBe(1);
    $this->get($this->pipeline.'?follow=overdue')->assertSee('Overdue');
    $late = $this->owner->inbox()->where('topic', 'recruiting_follow_up')->first();
    expect($late->data['title'])->toBe('Recruiting follow-up overdue');
    $this->travel(4)->days();
    expect(($this->runReminders)())->toBe(0)->and($this->candidate->notifications()->count())->toBe(0);
    $this->patchJson($this->follow, ['action' => 'complete', 'revision' => 2])->assertOk();
    $this->get($this->detail)->assertSee('Follow-up completed');
    (new DeliverNotice($late->id))->handle();
    expect($late->refresh()->mail_status)->toBe('skipped');
});

test('rescheduling and closing a position invalidate old reminders and reject stale edits', function () {
    ($this->date)('2027-01-03')->assertJsonValidationErrors('follow_up_on');
    ($this->date)('2027-01-04')->assertOk();
    expect(($this->runReminders)())->toBe(1);
    $old = $this->owner->notifications()->sole();
    ($this->date)('2027-01-05')->assertJsonValidationErrors('revision');
    ($this->date)('2027-01-05', 2)->assertOk();
    $this->get($this->detail)->assertSee('Follow-up rescheduled');
    (new DeliverNotice($old->id))->handle();
    expect($old->refresh()->mail_status)->toBe('skipped');
    $this->patchJson($this->detail, ['stage' => 'hired', 'revision' => 3])->assertOk();
    $this->get($this->detail)->assertSee('Follow-up cleared')->assertDontSee('Set follow-up');
    ($this->date)('2027-01-06', 4)->assertJsonValidationErrors('action');
    $this->travel(3)->days();
    expect(($this->runReminders)())->toBe(0);
});

test('follow-up access respects ownership, visibility and read-only permissions', function () {
    $this->actingAs($this->candidate)->patchJson($this->follow, [])->assertForbidden();
    ($this->date)('2027-01-04')->assertOk();
    $this->actingAs(User::factory()->create()->assignRole('employer'))->get($this->pipeline.'?entry='.$this->card->id)->assertNotFound();
    $this->patchJson($this->follow, ['action' => 'clear', 'revision' => 2])->assertNotFound();
    $this->owner->roles()->first()->revokePermissionTo('applications.own.update');
    $this->actingAs($this->owner->fresh())->patchJson($this->follow, ['action' => 'clear', 'revision' => 2])->assertForbidden();
    $this->profile->forceFill(['visibility' => 'private'])->save();
    $this->get(route('dashboard'))->assertDontSee('recruiting follow-up due');
    expect(($this->runReminders)())->toBe(0);
});

test('missed runs send only the current reminder and never reopen cleared follow-ups', function () {
    ($this->invite)(true);
    ($this->date)('2027-01-04')->assertOk();
    ($this->at)('2027-01-06 14:30');
    expect(($this->runReminders)())->toBe(3)
        ->and($this->owner->notifications()->where('topic', 'interview_day')->count())->toBe(0);
    $overdue = $this->owner->notifications()->where('topic', 'recruiting_follow_up')->sole();
    expect($overdue->data['context']['overdue'])->toBeTrue();
    $this->actingAs($this->owner)->patchJson($this->follow, ['action' => 'clear', 'revision' => 2])->assertOk();
    $this->get($this->pipeline.'?follow=scheduled')->assertDontSee($this->detail);
    (new DeliverNotice($overdue->id))->handle();
    expect($overdue->refresh()->mail_status)->toBe('skipped')->and(($this->runReminders)())->toBe(0);
});

test('expired proposals and revoked profile access are skipped without generating alerts', function () {
    ($this->invite)();
    $this->travel(1)->day();
    $this->profile->forceFill(['visibility' => 'private'])->save();
    expect(($this->runReminders)())->toBe(0);
    $this->profile->forceFill(['visibility' => 'public'])->save();
    $this->actingAs($this->owner)->patchJson($this->url, ['action' => 'offer', 'revision' => 1, 'slots' => ['2027-01-05T11:00']])->assertRedirect();
    $this->travel(1)->day();
    expect(($this->runReminders)())->toBe(0);
    $this->assertDatabaseMissing('notifications', ['topic' => 'interview_response']);
});
