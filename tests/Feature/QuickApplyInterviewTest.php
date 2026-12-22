<?php

use App\Enums\LinkType;
use App\Jobs\DeliverNotice;
use App\Models\ApplicationSubmission;
use App\Models\CandidateProfile;
use App\Models\ContactRequest;
use App\Models\Employer;
use App\Models\Interview;
use App\Models\JobListing;
use App\Models\MessageReport;
use App\Models\PipelineEntry;
use App\Models\User;
use App\Services\RecruitingReminders;
use Carbon\CarbonImmutable;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Notification::fake();
    $this->travelTo(CarbonImmutable::parse('2027-01-04 14:00:00', 'UTC'));
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->company = Employer::factory()->active()->for($this->owner)->create(['name' => 'Summit Motors']);
    $this->candidate = User::factory()->create(['name' => 'Casey Candidate'])->assignRole('candidate');
    $this->job = JobListing::factory()->published()->for($this->company)->create([
        'workplace' => 'remote', 'city' => null, 'zip_code' => null, 'state_code' => null,
        'link_type' => LinkType::OnSite, 'is_confidential' => true,
    ]);
    $this->actingAs($this->candidate)->post(route('candidate.submissions.store', $this->job), [
        'version' => $this->job->applicationVersion($this->candidate), 'experience' => 'Private work history',
        'consent' => 1, 'share_with_recruiter' => 1, 'published_at' => $this->job->published_at->timestamp,
    ])->assertSessionHasNoErrors();
    $this->entry = ApplicationSubmission::sole();
    $this->receipt = route('candidate.submissions.show', $this->entry);
    $this->applicant = route('employer.applicants.index', ['application' => $this->entry->id]);
    $this->update = route('employer.applicants.update', $this->entry);
    $this->schedule = route('interviews.application.store', $this->entry);
    $this->data = ['timezone' => 'America/Denver', 'format' => 'video', 'location' => 'https://meet.example.com/private',
        'duration' => 45, 'slots' => ['2027-01-07T10:00', '2027-01-06T08:00', '2027-01-08T12:00']];
    $this->interest = function ($template = 'video', $reply = 'interested') {
        $this->actingAs($this->owner)->post($this->update, ['template' => $template, 'status' => 'Submitted'])->assertSessionHasNoErrors();
        $this->actingAs($this->candidate)->patch(route('candidate.submissions.reply', $this->entry), compact('reply'))->assertSessionHasNoErrors();
        $this->actingAs($this->owner);
    };
    $this->scheduleMeeting = function () {
        $result = $this->actingAs($this->owner)->post($this->schedule, $this->data)->assertSessionHasNoErrors();
        $this->meeting = Interview::sole();
        $this->url = route('interviews.show', $this->meeting);
        $this->calendar = route('interviews.calendar', $this->meeting);
        $result->assertRedirect($this->url);
    };
    $this->respond = fn ($user, $action, $revision, $extra = []) => $this->actingAs($user)
        ->patchJson($this->url, compact('action', 'revision') + $extra);
});

test('an interested applicant without a profile chooses a time privately from their receipt', function () {
    $this->candidate->roles()->first()->revokePermissionTo('profile.own.view');
    $this->candidate->refresh();
    ($this->interest)();
    $this->get($this->applicant)->assertOk()->assertSee($this->schedule);
    $this->get($this->schedule)->assertOk()->assertSee('Casey Candidate')->assertSee('Send interview times')->assertDontSee('name="contact"', false);
    ($this->scheduleMeeting)();
    $this->assertDatabaseCount('contact_requests', 0);
    $this->assertDatabaseCount('candidate_profiles', 0);
    $this->assertDatabaseCount('pipeline_entries', 0);
    expect($this->meeting->application_submission_id)->toBe($this->entry->id)
        ->and($this->meeting->contact_request_id)->toBeNull()
        ->and(DB::table('interviews')->value('location'))->not->toContain('meet.example.com');
    $this->get($this->applicant)->assertOk()->assertSee($this->url)->assertDontSee('Schedule interview');
    $this->postJson($this->schedule, $this->data)->assertJsonValidationErrors('slots');
    $this->get($this->schedule)->assertRedirect($this->url);
    $this->get(route('interviews.index'))->assertSee('Casey Candidate');
    $this->actingAs($this->candidate)->get($this->receipt)->assertSee('Choose a time')->assertSee($this->url);
    $this->get(route('interviews.index'))->assertOk()->assertSee('Confidential')->assertDontSee('Summit Motors');
    $this->get($this->url)->assertOk()->assertSee($this->receipt)->assertSee('8:00 AM MST')
        ->assertDontSee('Summit Motors')->assertDontSee($this->data['location'])->assertDontSee('Private work history');
    $this->get($this->calendar)->assertNotFound();
    ($this->respond)($this->owner, 'confirm', 1, ['slot' => 0])->assertForbidden();
    ($this->respond)($this->candidate, 'confirm', 1, ['slot' => 0])->assertRedirect();
    $this->get($this->receipt)->assertSee('Interview · Confirmed')->assertDontSee('Interested in interview');
    $this->get(route('candidate.submissions.index'))->assertOk()->assertSee('Interview · Confirmed');
    $this->actingAs($this->owner)->get($this->applicant)->assertOk()->assertSee('Interview · Confirmed');
    foreach ([$this->candidate, $this->owner] as $user) {
        $this->actingAs($user)->get($this->url)->assertSee($this->data['location'])->assertSee($this->calendar);
        $this->get($this->calendar)->assertDownload()->assertSee('DTSTART:20270106T150000Z')->assertSee('DTEND:20270106T154500Z')
            ->assertDontSee('Summit Motors')->assertDontSee('Private work history');
    }
    $this->get(route('employer.analytics.recruiting'))->assertOk()
        ->assertViewHas('totals', fn ($stats) => $stats['invited'] === 1 && $stats['accepted'] === 1);
});

test('scheduling requires an interested response and the agreed format', function () {
    $this->actingAs($this->owner)->get($this->schedule)->assertNotFound();
    $this->postJson($this->schedule, $this->data)->assertNotFound();
    ($this->interest)('in_person');
    $this->postJson($this->schedule, $this->data)->assertJsonValidationErrors('format');
    $this->postJson($this->schedule, ['format' => 'onsite', 'contact' => 5] + $this->data)->assertJsonValidationErrors('contact');
    $this->post($this->schedule, ['format' => 'onsite', 'location' => 'Meet at reception'] + $this->data)->assertSessionHasNoErrors();
    $this->actingAs($this->candidate)->get(route('interviews.show', Interview::sole()))->assertOk()->assertSee('Meet at reception');
});

test('declining the initial invitation never authorizes scheduling', function () {
    ($this->interest)('phone', 'declined');
    $this->get($this->applicant)->assertDontSee('Schedule interview');
    $this->postJson($this->schedule, $this->data)->assertNotFound();
});

test('rescheduling keeps the confirmed slot until replacement and cancellation invalidates links', function () {
    ($this->interest)();
    ($this->scheduleMeeting)();
    ($this->respond)($this->candidate, 'confirm', 1, ['slot' => 0])->assertRedirect();
    ($this->respond)($this->candidate, 'request', 2)->assertRedirect();
    $this->get($this->url)->assertDontSee('share availability in Messages');
    ($this->respond)($this->owner, 'offer', 3, ['slots' => ['2027-01-08T11:30']])->assertRedirect();
    $this->get($this->calendar)->assertSee('DTSTART:20270106T150000Z');
    ($this->respond)($this->candidate, 'confirm', 1, ['slot' => 0])->assertJsonValidationErrors('revision');
    ($this->respond)($this->candidate, 'confirm', 4, ['slot' => 0])->assertRedirect();
    $this->get($this->calendar)->assertSee('DTSTART:20270108T183000Z');
    $decision = ['template' => 'rejection', 'status' => $this->entry->refresh()->status()];
    $this->actingAs($this->owner)->postJson($this->update, $decision)->assertJsonValidationErrors('status');
    ($this->respond)($this->candidate, 'cancel', 5)->assertRedirect();
    $this->get($this->calendar)->assertNotFound();
    $this->get(route('candidate.submissions.index'))->assertSee('Interview · Cancelled');
    $this->actingAs($this->owner)->postJson($this->schedule, $this->data)->assertJsonValidationErrors('slots');
    $this->post($this->update, $decision)->assertSessionHasNoErrors();
    $this->get($this->url)->assertNotFound();
});

test('withdrawal cancels the meeting, releases the calendar and skips outstanding reminders', function () {
    ($this->interest)();
    ($this->scheduleMeeting)();
    ($this->respond)($this->candidate, 'confirm', 1, ['slot' => 0])->assertRedirect();
    $this->travelTo(CarbonImmutable::parse('2027-01-05 15:30:00', 'UTC'));
    $service = app(RecruitingReminders::class);
    expect($service->run())->toBe(2)->and($service->run())->toBe(0);
    $notice = $this->candidate->notifications()->where('topic', 'interview_day')->sole();
    $this->patch(route('candidate.submissions.withdraw', $this->entry))->assertSessionHasNoErrors();
    expect($this->meeting->refresh()->status)->toBe('cancelled');
    foreach ([$this->candidate, $this->owner] as $person) {
        $this->actingAs($person)->get($this->url)->assertNotFound();
        $this->get($this->calendar)->assertNotFound();
    }
    (new DeliverNotice($notice->id))->handle();
    expect($notice->refresh()->mail_status)->toBe('skipped');
    $this->travelTo(CarbonImmutable::parse('2027-01-06 14:30:00', 'UTC'));
    expect($service->run())->toBe(0);
});

test('recruiters with consent to read the application cannot schedule or inspect an interview', function () {
    ($this->interest)();
    $recruiter = User::factory()->create()->assignRole('employer');
    $this->company->hiringMembers()->forceCreate(['owner_id' => $this->owner->id, 'user_id' => $recruiter->id,
        'role' => 'recruiter', 'accepted_at' => now(), 'expires_at' => now()->addDay()]);
    $this->post(route('employer.applicants.pipeline', $this->entry), ['revision' => 0, 'stage' => 'interested', 'assigned_to' => $recruiter->id])->assertSessionHasNoErrors();
    $this->actingAs($recruiter)->get($this->applicant)->assertSee('Private work history')->assertDontSee('Schedule interview');
    $this->postJson($this->schedule, $this->data)->assertNotFound();
    ($this->scheduleMeeting)();
    $this->get(route('employer.pipeline.index'))->assertOk()->assertSee($this->url);
    $this->actingAs($recruiter)->get($this->applicant)->assertDontSee('Interview · Awaiting confirmation')->assertDontSee($this->url);
    $this->actingAs($this->owner);
    $this->get(route('employer.pipeline.show', PipelineEntry::sole()))->assertOk()->assertSee($this->url);
    foreach ([$recruiter, User::factory()->create()->assignRole('candidate')] as $other) {
        $this->actingAs($other)->get($this->url)->assertNotFound();
        $this->get(route('interviews.index'))->assertDontSee($this->url);
        ($this->respond)($other, 'cancel', 1)->assertNotFound();
    }
});

test('paused or blocked accounts and transferred companies cannot send or access interview details', function (string $change) {
    ($this->interest)();
    ($this->scheduleMeeting)();
    $notice = $this->candidate->notifications()->where('topic', 'interviews')->sole();
    if ($change === 'paused') {
        MessageReport::forceCreate(['sender_id' => $this->owner->id, 'sent_at' => now(), 'evidence' => 'test', 'reason' => 'spam', 'restricted_until' => now()->addDay()]);
    } elseif ($change === 'blocked') {
        $profile = CandidateProfile::forceCreate(['user_id' => $this->candidate->id, 'handle' => 'casey', 'display_name' => 'Private']);
        ContactRequest::forceCreate(['candidate_profile_id' => $profile->id, 'sender_id' => $this->owner->id, 'employer_id' => $this->company->id,
            'status' => 'blocked', 'introduction' => 'Earlier contact']);
    } else {
        $this->company->user()->associate(User::factory()->create()->assignRole('employer'))->save();
    }
    $this->get($this->url)->assertNotFound();
    ($this->respond)($this->candidate, 'confirm', 1, ['slot' => 0])->assertNotFound();
    (new DeliverNotice($notice->id))->handle();
    expect($notice->refresh()->mail_status)->toBe('skipped');
})->with(['paused', 'blocked', 'transferred']);

test('the contact scheduler and Quick Apply cannot offer two active interviews for the same job', function () {
    ($this->interest)();
    $profile = CandidateProfile::forceCreate(['user_id' => $this->candidate->id, 'handle' => 'casey-candidate',
        'display_name' => 'Casey', 'headline' => 'Advisor', 'intro' => 'Service', 'skills' => 'Repairs', 'visibility' => 'employers']);
    $thread = ContactRequest::forceCreate(['candidate_profile_id' => $profile->id, 'sender_id' => $this->owner->id,
        'employer_id' => $this->company->id, 'status' => 'accepted', 'introduction' => 'Welcome', 'responded_at' => now()]);
    $card = PipelineEntry::forceCreate(['job_listing_id' => $this->job->id, 'candidate_profile_id' => $profile->id,
        'employer_id' => $this->company->id, 'user_id' => $this->owner->id, 'stage' => 'interested']);
    ($this->scheduleMeeting)();
    $this->get(route('interviews.create', $card))->assertRedirect($this->url);
    $this->postJson(route('interviews.store', $card), ['contact' => $thread->id] + $this->data)->assertJsonValidationErrors('slots');
    $this->assertDatabaseCount('interviews', 1);
});

test('unanswered proposals expire and can be replaced but declines close the invitation', function () {
    ($this->interest)();
    ($this->scheduleMeeting)();
    $this->travel(25)->hours();
    $service = app(RecruitingReminders::class);
    expect($service->run())->toBe(2)->and($service->run())->toBe(0);
    $this->travel(5)->days();
    $this->get($this->applicant)->assertOk()->assertSee('Expired')->assertSee('Schedule interview');
    $this->post($this->schedule, ['slots' => ['2027-01-13T10:00']] + $this->data)->assertSessionHasNoErrors();
    $this->url = route('interviews.show', Interview::latest('id')->firstOrFail());
    $this->actingAs($this->candidate)->get($this->receipt)->assertSee($this->url);
    ($this->respond)($this->candidate, 'decline', 1)->assertRedirect();
    $this->actingAs($this->owner)->get($this->applicant)->assertDontSee('Schedule interview');
    $this->postJson($this->schedule, ['slots' => ['2027-01-14T10:00']] + $this->data)->assertJsonValidationErrors('slots');
    $this->assertDatabaseCount('interviews', 2);
});

test('short notice phone bookings issue one private hour reminder per participant', function () {
    ($this->interest)('phone');
    $this->data = ['format' => 'phone', 'location' => 'Phone (303) 555-0100', 'slots' => ['2027-01-04T07:45']] + $this->data;
    ($this->scheduleMeeting)();
    ($this->respond)($this->candidate, 'confirm', 1, ['slot' => 0])->assertRedirect();
    $service = app(RecruitingReminders::class);
    expect($service->run())->toBe(2)->and($service->run())->toBe(0);
    foreach ([$this->candidate, $this->owner] as $person) {
        $notice = $person->notifications()->where('topic', 'interview_hour')->sole();
        expect(json_encode($notice->data))->not->toContain('555-0100', 'Summit Motors', 'Casey Candidate');
        (new DeliverNotice($notice->id))->handle();
        expect($notice->refresh()->mail_status)->toBe('sent');
    }
});
