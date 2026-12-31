<?php

use App\Enums\LinkType;
use App\Jobs\DeliverNotice;
use App\Models\ApplicationSubmission;
use App\Models\CalendarConnection;
use App\Models\CandidateProfile;
use App\Models\ContactRequest;
use App\Models\Employer;
use App\Models\Interview;
use App\Models\JobListing;
use App\Models\MessageReport;
use App\Models\PipelineEntry;
use App\Models\User;
use App\Services\InterviewManagement;
use App\Services\RecruitingReminders;
use Carbon\CarbonImmutable;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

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
    $this->manage = function (User $person, string $action, array $fields = []) {
        $meeting = $this->meeting->refresh();

        return $this->actingAs($person)->patchJson(route('interviews.manage', $meeting), $fields + [
            'action' => $action, 'version' => $meeting->management_revision, 'revision' => $meeting->revision,
        ]);
    };
    $this->seat = function ($role = 'recruiter', $company = null) {
        $user = User::factory()->create()->assignRole('employer');

        return ($company ?? $this->company)->hiringMembers()->forceCreate([
            'owner_id' => $this->owner->id, 'user_id' => $user->id,
            'role' => $role, 'accepted_at' => now(), 'expires_at' => now()->addDay(),
        ]);
    };
});

test('a recruiter calendar can block approval of an existing appointment without disclosing details', function () {
    ($this->interest)();
    $seat = ($this->seat)();
    config(['services.calendars.google' => ['client_id' => 'id', 'client_secret' => 'secret']]);
    CalendarConnection::forceCreate([
        'user_id' => $seat->user_id, 'provider' => 'google', 'access_token' => 'test-google',
        'refresh_token' => 'refresh', 'expires_at' => now()->addHour(),
    ]);
    Http::fake(['https://www.googleapis.com/*' => Http::response([
        'calendars' => ['primary' => ['busy' => [['start' => '2027-01-06T15:00:00Z', 'end' => '2027-01-06T16:00:00Z']]]],
    ])]);
    $this->data['seat'] = $seat->id;
    ($this->scheduleMeeting)();
    ($this->respond)($this->candidate, 'confirm', 1, ['slot' => 0])->assertRedirect();
    Http::assertNothingSent();
    ($this->manage)($this->candidate, 'approve')->assertJsonValidationErrors('calendar')->assertDontSee('test-google');
    expect($this->meeting->refresh()->interviewer_approved_at)->toBeNull()->and($this->meeting->status)->toBe('confirmed');
});

test('a calendar outage blocks a replacement without cancelling the original appointment or disabling change requests', function () {
    ($this->interest)();
    ($this->scheduleMeeting)();
    ($this->respond)($this->candidate, 'confirm', 1, ['slot' => 0])->assertRedirect();
    config(['services.calendars.google' => ['client_id' => 'id', 'client_secret' => 'secret']]);
    CalendarConnection::forceCreate([
        'user_id' => $this->candidate->id, 'provider' => 'google', 'access_token' => 'test-google',
        'refresh_token' => 'refresh', 'expires_at' => now()->addHour(),
    ]);
    Http::fake(['https://www.googleapis.com/*' => Http::response('private event data', 503)]);
    ($this->respond)($this->owner, 'offer', 2, ['slots' => ['2027-01-08T11:30']])->assertRedirect();
    Http::assertNothingSent();
    $this->actingAs($this->candidate)->get($this->url)->assertOk()->assertSee('check a connected calendar')
        ->assertDontSee('private event data')->assertDontSee('Confirm time');
    ($this->respond)($this->candidate, 'confirm', 3, ['slot' => 0])->assertJsonValidationErrors('calendar')->assertDontSee('private event data');
    ($this->respond)($this->candidate, 'request', 3)->assertRedirect();
    expect($this->meeting->refresh()->starts_at->toDateTimeString())->toBe('2027-01-06 15:00:00');
});

test('recruiting timeline orders Quick Apply invitation and rescheduling milestones once', function () {
    ($this->interest)();
    ($this->scheduleMeeting)();
    ($this->respond)($this->candidate, 'confirm', 1, ['slot' => 0])->assertRedirect();
    ($this->respond)($this->candidate, 'request', 2)->assertRedirect();
    ($this->respond)($this->owner, 'offer', 3, ['slots' => ['2027-01-08T11:30']])->assertRedirect();
    ($this->respond)($this->candidate, 'confirm', 4, ['slot' => 0])->assertRedirect();
    $url = route('employer.applicants.record', $this->entry).'?tab=activity&order=oldest';
    $this->actingAs($this->owner)->get($url)->assertOk()->assertSeeInOrder([
        'Application submitted', 'Video interview invitation sent', 'Candidate expressed interest', 'Interview times offered',
        'Interview confirmed', 'New interview times requested', 'New interview times offered', 'Interview rescheduled',
    ])->assertSee('11:30 AM MST')->assertDontSee($this->data['location']);
    $this->get($url.'&type=interviews')->assertOk()->assertDontSee('Application submitted')->assertSee('View interview');
});

test('guided workflow advances linked cards only after confirmed actions and preserves cancelled history', function () {
    $this->actingAs($this->owner)->post(route('employer.applicants.pipeline', $this->entry), [
        'revision' => 0, 'stage' => 'shortlisted', 'assigned_to' => null,
    ])->assertSessionHasNoErrors();
    $card = PipelineEntry::sole();
    $record = route('employer.pipeline.record', $card);
    $settings = route('employer.pipeline.advancement', $card);
    $this->get($record)->assertOk()->assertSee('Review application')->assertSee('Enable stage updates');
    expect($card->auto_advance)->toBeFalse();
    $this->from($record)->patch($settings, ['revision' => $card->revision, 'enabled' => 1])->assertRedirect($record)->assertSessionHas('notice');
    $this->patch($settings, ['revision' => $card->revision, 'enabled' => 0])->assertSessionHasErrors('revision');
    expect($card->refresh()->auto_advance)->toBeTrue()->and($card->stage->value)->toBe('shortlisted');

    $this->post($this->update, ['template' => 'video', 'status' => 'Submitted'])->assertSessionHasNoErrors();
    expect($card->refresh()->stage->value)->toBe('contacted');
    $this->get($record)->assertSee('Awaiting interview reply')->assertDontSee('Schedule interview');
    $this->actingAs($this->candidate)->patch(route('candidate.submissions.reply', $this->entry), ['reply' => 'interested'])->assertSessionHasNoErrors();
    expect($card->refresh()->stage->value)->toBe('interested');
    ($this->scheduleMeeting)();
    $this->get($record)->assertSee('Waiting for a time selection');
    expect($card->refresh()->stage->value)->toBe('interested');
    ($this->respond)($this->candidate, 'confirm', 1, ['slot' => 0])->assertRedirect();
    expect($card->refresh()->stage->value)->toBe('interviewing');
    $this->actingAs($this->owner)->get($record)->assertSee('Prepare for the interview')->assertSee('aria-current="step"', false);
    ($this->respond)($this->owner, 'cancel', 2)->assertRedirect();
    $this->get($record)->assertSee('Reschedule interview');
    expect($card->refresh()->stage->value)->toBe('interviewing')
        ->and($card->activities()->where('automatic', true)->whereNull('actor_id')->count())->toBe(3);
    $this->get(route('employer.pipeline.show', $card))->assertSee('Automatic stage update');
    $this->patch($settings, ['revision' => $card->revision, 'enabled' => 0])->assertSessionHasNoErrors();
    expect($card->refresh()->auto_advance)->toBeFalse();
});

test('guided workflow leaves manual, closed and more advanced cards alone', function (string $stage, bool $enabled) {
    $this->actingAs($this->owner)->post(route('employer.applicants.pipeline', $this->entry), [
        'revision' => 0, 'stage' => $stage, 'assigned_to' => null,
    ])->assertSessionHasNoErrors();
    $card = PipelineEntry::sole();
    $card->forceFill(['auto_advance' => $enabled])->save();
    ($this->interest)();
    expect($card->refresh()->stage->value)->toBe($stage)->and($card->activities()->where('automatic', true)->count())->toBe(0);
})->with([['shortlisted', false], ['interviewing', true], ['rejected', true], ['hired', true]]);

test('candidate record follows the interview and keeps cancelled history', function () {
    ($this->interest)();
    $record = route('employer.applicants.record', $this->entry);
    $this->get($record)->assertOk()->assertSee('Schedule interview');
    ($this->scheduleMeeting)();
    $this->get($record)->assertOk()->assertSee('View interview')->assertSee($this->url)->assertDontSee('Send decision');
    ($this->respond)($this->owner, 'cancel', $this->meeting->revision)->assertSessionHasNoErrors();
    $this->get($record)->assertOk()->assertSee('Reschedule interview')->assertSee('Cancelled')->assertSee($this->url);
});

test('the owner can start invitations and schedule from the inbox, board, list and activity dialog', function () {
    $this->actingAs($this->owner)->post(route('employer.applicants.pipeline', $this->entry), [
        'revision' => 0, 'stage' => 'interviewing', 'assigned_to' => null,
    ])->assertSessionHasNoErrors();
    $invite = route('employer.applicants.compose', ['applications' => [$this->entry->id], 'interview' => 1]);
    $board = route('employer.pipeline.index');
    $screens = [$this->applicant, $board, $board.'?view=list', route('employer.pipeline.show', PipelineEntry::sole())];
    foreach ($screens as $screen) {
        $this->get($screen)->assertOk()->assertSee('Invite to interview')->assertSee($invite)->assertDontSee('Write update');
    }
    $this->get($invite)->assertOk()->assertSee('Interview format')->assertSee('Phone interview')
        ->assertSee('Video interview')->assertSee('In-person interview')->assertDontSee('Still under consideration');
    $this->post(route('employer.applicants.preview'), [
        'applications' => [$this->entry->id], 'interview' => 1, 'kind' => 'rejection', 'communication_body' => 'This is a test message.',
    ])->assertSessionHasErrors('kind');
    $this->post($this->update, ['template' => 'video', 'status' => 'Submitted'])->assertSessionHasNoErrors();
    foreach ($screens as $screen) {
        $this->get($screen)->assertOk()->assertSee('Awaiting interview reply')->assertDontSee($this->schedule)->assertDontSee($invite);
    }
    $this->actingAs($this->candidate)->patch(route('candidate.submissions.reply', $this->entry), ['reply' => 'interested'])->assertSessionHasNoErrors();
    $this->actingAs($this->owner);
    foreach ($screens as $screen) {
        $this->get($screen)->assertOk()->assertSee('Schedule interview')->assertSee($this->schedule);
    }
    ($this->scheduleMeeting)();
    foreach ($screens as $screen) {
        $this->get($screen)->assertOk()->assertSee('View interview')->assertSee($this->url)->assertDontSee($this->schedule);
    }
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

test('cancelled appointments stay off calendars while either party can start a replacement', function (string $actor) {
    ($this->interest)();
    ($this->scheduleMeeting)();
    ($this->respond)($this->candidate, 'confirm', 1, ['slot' => 0])->assertRedirect();
    ($this->respond)($this->$actor, 'cancel', 2)->assertRedirect();
    $this->actingAs($this->owner)->get($this->applicant)->assertOk()->assertSee('Reschedule interview');
    $this->get($this->url)->assertOk()->assertSee('Reschedule interview');
    $this->actingAs($this->candidate)->get($this->url)->assertSee('Request reschedule');
    ($this->respond)($this->candidate, 'request', 3)->assertRedirect();
    ($this->respond)($this->candidate, 'request', 4)->assertJsonValidationErrors('revision');
    $this->get($this->calendar)->assertNotFound();
    expect($this->meeting->refresh()->status)->toBe('cancelled')
        ->and($this->meeting->reschedule_requested_at)->not->toBeNull()
        ->and($this->owner->notifications()->where('data->title', 'Interview reschedule requested')->count())->toBe(1);
    $this->actingAs($this->owner)->get(route('employer.actions.index'))->assertOk()->assertSee('Reschedule interview');
    $this->get($this->schedule)->assertSee('Send new interview times');
    $this->post($this->schedule, ['previous' => $this->meeting->id] + $this->data)->assertSessionHasNoErrors();
    $replacement = Interview::latest('id')->first();
    expect($replacement->id)->not->toBe($this->meeting->id)
        ->and($replacement->round_number)->toBe(1)->and($replacement->starts_at)->toBeNull();
    $this->actingAs($this->candidate)->get($this->url)->assertDontSee('Request reschedule');
    $this->patchJson(route('interviews.update', $replacement), ['action' => 'confirm', 'revision' => 1, 'slot' => 1])->assertRedirect();
    $this->get($this->calendar)->assertNotFound();
    $this->get(route('interviews.calendar', $replacement))->assertOk();
})->with(['owner', 'candidate']);

test('a post-interview update shares an estimate without exposing attendance or restarting invitations', function () {
    ($this->interest)();
    ($this->scheduleMeeting)();
    ($this->respond)($this->candidate, 'confirm', 1, ['slot' => 0])->assertRedirect();
    $this->travelTo(CarbonImmutable::parse('2027-01-06 15:46 UTC'));
    ($this->manage)($this->owner, 'attendance', ['attendance' => 'completed'])->assertRedirect();
    $data = ['applications' => [$this->entry->id], 'kind' => 'consideration', 'communication_body' => 'Thanks for coming in.',
        'next_steps' => 'We will call with a decision.', 'expected_response_on' => '2027-01-11'];
    $preview = route('employer.applicants.preview');
    $this->post($preview, ['kind' => 'video'] + $data)->assertSessionHasErrors('applications');
    $token = $this->post($preview, $data)->assertOk()->viewData('preview');
    $this->post(route('employer.applicants.send'), ['communication_preview' => $token, 'confirmed' => 1])->assertSessionHasNoErrors();
    $notice = $this->candidate->notifications()->where('data->context->event', 'communication')->sole();
    (new DeliverNotice($notice->id))->handle();
    expect($notice->fresh()->mail_status)->toBe('sent');
    $this->actingAs($this->candidate)->get($this->receipt)->assertSee('Expected response by · Jan 11, 2027')
        ->assertSee('We will call with a decision.')->assertDontSee('Record attendance')->assertDontSee('Decline invitation')
        ->assertDontSee($this->data['location'])->assertDontSee('Schedule next round');
});

test('the application timeline keeps shared interview changes after a decision without private scheduling details', function () {
    ($this->interest)();
    ($this->scheduleMeeting)();
    ($this->respond)($this->candidate, 'confirm', 1, ['slot' => 0])->assertRedirect();
    ($this->respond)($this->candidate, 'request', 2)->assertRedirect();
    ($this->respond)($this->owner, 'offer', 3, ['slots' => ['2027-01-08T11:30']])->assertRedirect();
    ($this->respond)($this->candidate, 'confirm', 4, ['slot' => 0])->assertRedirect();
    ($this->respond)($this->candidate, 'cancel', 5)->assertRedirect();
    $this->assertDatabaseCount('application_interview_events', 6);
    $this->actingAs($this->owner)->post($this->update, ['template' => 'rejection', 'status' => $this->entry->refresh()->status()])->assertSessionHasNoErrors();
    $this->get(route('employer.applicants.record', $this->entry).'?tab=activity')->assertOk()
        ->assertSeeInOrder(['Not selected', 'Interview cancelled', 'Interview rescheduled', 'Interview confirmed'])
        ->assertDontSee($this->url)->assertDontSee($this->data['location']);
    $this->actingAs($this->candidate)->get($this->receipt)->assertOk()
        ->assertSeeInOrder(['Not selected', 'Interview cancelled', 'Interview rescheduled', '11:30 AM MST', 'New interview times offered',
            'New interview times requested', '8:00 AM MST', 'Interview times offered', 'You expressed interest', 'Video interview invitation'])
        ->assertDontSee($this->url)->assertDontSee($this->data['location'])->assertDontSee('Summit Motors');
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

test('owners manage encrypted preparation without changing an offer or exposing notes', function () {
    ($this->interest)();
    $this->data += ['preparation' => 'Discuss ASE scores', 'round_type' => 'screen'];
    ($this->scheduleMeeting)();
    $this->get($this->url)->assertOk()->assertSee('Round 1 · Initial screening')->assertSee('Discuss ASE scores');
    $this->travel(5)->minutes();
    ($this->manage)($this->owner, 'notes', ['preparation' => 'Check references'])->assertRedirect($this->url);
    ($this->manage)($this->owner, 'notes', ['preparation' => 'stale', 'version' => 1])->assertJsonValidationErrors('version');
    ($this->manage)($this->candidate, 'notes', ['preparation' => 'edit'])->assertForbidden();
    expect($this->meeting->preparation)->toBe('Check references')
        ->and($this->meeting->getRawOriginal('preparation'))->not->toContain('Check references')
        ->and($this->meeting->toArray())->not->toHaveKey('preparation')
        ->and($this->meeting->updated_at->equalTo($this->meeting->created_at))->toBeTrue();
    ($this->respond)($this->candidate, 'confirm', 1, ['slot' => 0])->assertRedirect();
    $this->get($this->url)->assertOk()->assertDontSee('Check references')->assertDontSee('Private notes');
    $this->get($this->calendar)->assertOk()->assertDontSee('Check references');
    $this->get($this->receipt)->assertSee('Application timeline')->assertDontSee('Discuss ASE scores')->assertDontSee('Check references');
    $this->assertDatabaseCount('application_interview_events', 2);
});

test('the employer calendar uses local days and restricts the agenda to the viewer', function () {
    ($this->interest)();
    $this->data['slots'] = ['2027-01-06T23:30'];
    ($this->scheduleMeeting)();
    $params = ['date' => '2027-01-06', 'zone' => 'America/Denver'];
    $month = route('interviews.calendar.index', $params);
    $this->get($month)->assertOk()->assertDontSee('Casey Candidate');
    ($this->respond)($this->candidate, 'confirm', 1, ['slot' => 0])->assertRedirect();
    $this->get($month)->assertForbidden();
    $this->actingAs($this->owner)->get($month)->assertOk()->assertSee('January 2027')->assertSee('11:30 PM MST')
        ->assertSee('Casey Candidate')->assertSee($this->url)->assertDontSee($this->data['location']);
    $this->get(route('interviews.calendar.index', ['date' => '2027-01-06']))->assertDontSee('Casey Candidate');
    $this->get(route('interviews.calendar.index', ['date' => '2027-01-07']))->assertSee('1:30 AM EST');
    $this->getJson(route('interviews.calendar.index', ['date' => 'bad', 'zone' => 'any']))->assertJsonValidationErrors(['date', 'zone']);
    $this->actingAs(User::factory()->create()->assignRole('employer'))->get($month)->assertOk()->assertDontSee($this->url);
});

test('attendance is private and only completed appointments unlock the next Quick Apply round', function () {
    ($this->interest)();
    ($this->scheduleMeeting)();
    ($this->respond)($this->candidate, 'confirm', 1, ['slot' => 0])->assertRedirect();
    $record = fn ($result) => ($this->manage)($this->owner, 'attendance', ['attendance' => $result]);
    $record('completed')->assertJsonValidationErrors('attendance');
    $this->travelTo(CarbonImmutable::parse('2027-01-06 15:46 UTC'));
    $review = route('interviews.index', ['view' => 'attendance']);
    $this->get($review)->assertOk()->assertSee($this->url);
    ($this->manage)($this->candidate, 'attendance', ['attendance' => 'completed'])->assertForbidden();
    $record('no_show')->assertRedirect();
    $this->get($review)->assertDontSee($this->url);
    $this->get($this->url)->assertSee('No-show')->assertDontSee('Schedule round 2');
    $this->get($this->schedule)->assertNotFound();
    $this->actingAs($this->candidate)->get($this->url)->assertDontSee('No-show');
    $record('completed')->assertRedirect();
    $this->get($this->url)->assertSee('Schedule round 2');
    $this->get($this->schedule)->assertOk()->assertSee('Round 2');
    $next = ['slots' => ['2027-01-08T09:00'], 'format' => 'onsite', 'location' => 'Service desk', 'round_type' => 'skills'] + $this->data;
    $this->postJson($this->schedule, $next)->assertJsonValidationErrors('previous');
    $this->post($this->schedule, $next + ['previous' => $this->meeting->id])->assertSessionHasNoErrors();
    $second = Interview::latest('id')->firstOrFail();
    expect($second->round_number)->toBe(2)->and($second->format)->toBe('onsite');
    $record('cancelled')->assertJsonValidationErrors('attendance');
    $this->actingAs($this->candidate)->get(route('interviews.show', $second))->assertOk()
        ->assertSee('Round 2 · Skills assessment')->assertSee($this->url)->assertDontSee('Record attendance');
});

test('a named recruiter needs separate approval and confirmation for temporary meeting access', function () {
    ($this->interest)();
    $seat = ($this->seat)();
    $this->data += ['seat' => $seat->id, 'preparation' => 'Private scorecard'];
    ($this->scheduleMeeting)();
    $brief = route('interviews.brief', $this->meeting);
    $month = route('interviews.calendar.index', ['date' => '2027-01-06']);
    $this->actingAs($this->candidate)->get($this->url)->assertOk()->assertSee($seat->user->name)->assertSee('Approve interviewer');
    ($this->respond)($this->candidate, 'confirm', 1, ['slot' => 0])->assertRedirect();
    $this->actingAs($seat->user)->get($brief)->assertNotFound();
    $this->get($month)->assertDontSee($brief);
    ($this->manage)($this->owner, 'approve')->assertForbidden();
    ($this->manage)($this->candidate, 'approve')->assertRedirect();
    $this->actingAs($seat->user)->get($brief)->assertOk()->assertSee($this->data['location'])
        ->assertDontSee('Private scorecard')->assertDontSee('Private work history')->assertDontSee('Casey Candidate');
    $this->get($month)->assertOk()->assertSee($brief)->assertDontSee('Casey Candidate');
    $other = new Interview;
    $other->duration = 30;
    $start = $this->meeting->refresh()->starts_at;
    expect(fn () => InterviewManagement::checkConflict($other, $seat->user, $start->addMinutes(20)))
        ->toThrow(ValidationException::class);
    InterviewManagement::checkConflict($other, $seat->user, $start->addMinutes(45));
    $this->get($this->url)->assertNotFound();
    $this->get($this->calendar)->assertNotFound();
    ($this->manage)($seat->user, 'notes', ['preparation' => 'Attempt'])->assertNotFound();
    $this->travelTo(CarbonImmutable::parse('2027-01-06 14:20 UTC'));
    expect(app(RecruitingReminders::class)->run())->toBe(3);
    $notice = $seat->user->notifications()->where('topic', 'interview_hour')->sole();
    expect($notice->data['route'])->toBe('interviews.brief');
    $seat->releaseAssignments($this->owner);
    (new DeliverNotice($notice->id))->handle();
    expect($notice->refresh()->mail_status)->toBe('skipped');
    $this->get($brief)->assertNotFound();
    expect($this->meeting->refresh()->interviewer_approved_at)->toBeNull();
});

test('assignment rejects invalid seats and a declined interviewer does not cancel the appointment', function () {
    ($this->interest)();
    ($this->scheduleMeeting)();
    $company = Employer::factory()->active()->for($this->owner)->create();
    $pending = ($this->seat)();
    $pending->forceFill(['accepted_at' => null])->save();
    foreach ([$pending, ($this->seat)('viewer'), ($this->seat)('recruiter', $company)] as $invalid) {
        ($this->manage)($this->owner, 'assign', ['seat' => $invalid->id])->assertNotFound();
    }
    $seat = ($this->seat)();
    ($this->manage)($this->owner, 'assign', ['seat' => $seat->id])->assertRedirect();
    ($this->manage)($this->candidate, 'decline')->assertRedirect();
    expect($this->meeting->refresh()->interviewer_id)->toBeNull();
    ($this->respond)($this->candidate, 'confirm', 1, ['slot' => 0])->assertRedirect();
    expect($this->meeting->refresh()->label())->toBe('Confirmed');
});

test('ending a confirmed assignment withdraws access and invalidates pending email', function (string $action) {
    ($this->interest)();
    $seat = ($this->seat)();
    $this->data['seat'] = $seat->id;
    ($this->scheduleMeeting)();
    ($this->manage)($this->candidate, 'approve')->assertRedirect();
    ($this->respond)($this->candidate, 'confirm', 1, ['slot' => 0])->assertRedirect();
    $brief = route('interviews.brief', $this->meeting);
    $this->actingAs($seat->user)->get(route('interviews.index'))->assertOk()->assertSee($brief)->assertDontSee('Casey Candidate');
    $pending = $seat->user->notifications()->sole();
    (match ($action) {
        'withdraw' => $this->actingAs($this->candidate)->patch(route('candidate.submissions.withdraw', $this->entry)),
        'cancel' => ($this->respond)($this->owner, 'cancel', 2),
        'revoke' => ($this->manage)($this->candidate, 'decline'),
        'remove' => ($this->manage)($this->owner, 'assign', ['seat' => null]),
    })->assertRedirect();
    $this->actingAs($seat->user)->get($brief)->assertNotFound();
    (new DeliverNotice($pending->id))->handle();
    expect($pending->refresh()->mail_status)->toBe('skipped');
    $removal = $seat->user->notifications()->where('id', '!=', $pending->id)->sole();
    expect($removal->data['route'])->toBe('interviews.calendar.index');
    (new DeliverNotice($removal->id))->handle();
    expect($removal->refresh()->mail_status)->toBe('sent');
})->with(['withdraw', 'cancel', 'revoke', 'remove']);
