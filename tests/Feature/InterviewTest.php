<?php

use App\Enums\HiringStage;
use App\Jobs\DeliverNotice;
use App\Models\CalendarConnection;
use App\Models\CandidateProfile;
use App\Models\ContactRequest;
use App\Models\Employer;
use App\Models\Interview;
use App\Models\JobListing;
use App\Models\MessageReport;
use App\Models\PipelineEntry;
use App\Models\User;
use App\Notifications\PortalNotice;
use Carbon\CarbonImmutable;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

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
    $this->invite = function () {
        $response = $this->actingAs($this->owner)->post($this->schedule, $this->data)->assertSessionHasNoErrors();
        $this->meeting = Interview::latest('id')->firstOrFail();
        $this->url = route('interviews.show', $this->meeting);
        $this->calendar = route('interviews.calendar', $this->meeting);
        $response->assertRedirect($this->url);
    };
    $this->respond = fn ($person, $action, $revision, $extra = []) => $this->actingAs($person)->patchJson($this->url, compact('action', 'revision') + $extra);
});

test('a pipeline invitation checks manual calendar conflicts and rescheduling retains the old time', function () {
    config(['services.calendars.google' => ['client_id' => 'id', 'client_secret' => 'secret']]);
    CalendarConnection::forceCreate([
        'user_id' => $this->owner->id, 'provider' => 'google', 'access_token' => 'test-google',
        'refresh_token' => 'refresh', 'expires_at' => now()->addHour(),
    ]);
    $busy = ['calendars' => ['primary' => ['busy' => [['start' => '2027-01-06T15:30:00Z', 'end' => '2027-01-06T16:00:00Z']]]]];
    Http::fake(['https://www.googleapis.com/*' => Http::response($busy)]);
    $this->actingAs($this->owner)->postJson($this->schedule, $this->data)->assertJsonValidationErrors('calendar');
    expect(Interview::count())->toBe(0);
    $this->data['slots'] = ['2027-01-06T09:00'];
    ($this->invite)();
    ($this->respond)($this->candidate, 'confirm', 1, ['slot' => 0])->assertRedirect();
    ($this->respond)($this->owner, 'offer', 2, ['slots' => ['2027-01-06T08:00']])->assertJsonValidationErrors('calendar');
    expect($this->meeting->refresh()->starts_at->toDateTimeString())->toBe('2027-01-06 16:00:00');
});

test('recruiting timeline keeps conversation metadata company scoped and interview changes job scoped', function () {
    ($this->invite)();
    ($this->respond)($this->candidate, 'confirm', 1, ['slot' => 0])->assertRedirect();
    ($this->respond)($this->owner, 'cancel', 2)->assertRedirect();
    $this->actingAs($this->candidate)->postJson(route('messages.show', $this->contact), [
        'body' => 'Private message text', 'client_id' => (string) Str::uuid(),
    ])->assertCreated();
    $this->actingAs($this->owner);
    $url = route('employer.pipeline.record', $this->card).'?tab=activity';
    $this->get($url)->assertOk()->assertSee('Contact request accepted')->assertSee('Message received')
        ->assertSeeInOrder(['Interview cancelled', 'Interview confirmed', 'Interview times offered'])
        ->assertSee('8:00 AM MST')->assertDontSee('Private message text')->assertDontSee($this->data['location']);
    expect($this->contact->messages()->sole()->read_at)->toBeNull();
    $other = ($this->position)($this->company, $this->profile);
    $activity = fn (string $page) => $this->get($page)->assertOk()->viewData('timeline')['events']->getCollection();
    $events = $activity(route('employer.pipeline.record', $other).'?tab=activity');
    expect($events->pluck('title'))->toContain('Message received')->not->toContain('Interview confirmed')
        ->and($events->pluck('note'))->not->toContain('Private internal note');
    $different = ($this->position)(Employer::factory()->active()->for($this->owner)->create(), $this->profile);
    expect($activity(route('employer.pipeline.record', $different).'?tab=activity'))->toBeEmpty();
    $this->contact->forceFill(['status' => 'blocked'])->save();
    expect($activity($url)->pluck('title'))->toContain('Contact request closed')
        ->not->toContain('Contact request blocked', 'Message received', 'Interview confirmed');
});

test('guided workflow checks the exact sourced position before advancing on confirmation', function () {
    $other = ($this->position)($this->company, $this->profile);
    $other->forceFill(['auto_advance' => true])->save();
    $this->card->forceFill(['auto_advance' => true])->save();
    ($this->invite)();
    expect($this->card->refresh()->stage)->toBe(HiringStage::Interested);
    ($this->respond)($this->candidate, 'confirm', 1, ['slot' => 0])->assertRedirect();
    expect($this->card->refresh()->stage)->toBe(HiringStage::Interviewing)
        ->and($other->refresh()->stage)->toBe(HiringStage::Interested);
});

test('a pipeline invitation supports self scheduling and a return to specific times', function () {
    $this->actingAs($this->owner)->putJson(route('interviews.availability.update'), [
        'enabled' => 1, 'timezone' => 'America/Denver', 'notice' => 4, 'buffer' => 10, 'revision' => 0,
        'hours' => [3 => [['start' => '08:00', 'end' => '09:00']]],
    ])->assertRedirect();
    $this->data['mode'] = 'availability';
    ($this->invite)();
    expect($this->meeting->booking_until)->not->toBeNull();
    $this->actingAs($this->candidate)->get($this->url)->assertSee('Choose an interview time');
    ($this->respond)($this->candidate, 'request', 1)->assertRedirect();
    ($this->respond)($this->owner, 'offer', 2, ['slots' => ['2027-01-06T10:00']])->assertRedirect();
    expect($this->meeting->refresh()->booking_until)->toBeNull();
    ($this->respond)($this->candidate, 'confirm', 3, ['slot' => 0])->assertRedirect();
});

test('an accepted connection can schedule from candidate actions until the request is resolved', function () {
    ($this->invite)();
    $center = route('candidate.actions.index');
    $this->actingAs($this->candidate)->get($center)->assertOk()->assertSee('Choose interview time')
        ->assertSee('Summit Motors')->assertSee($this->url)->assertDontSee('Private internal note')->assertDontSee($this->data['location']);
    ($this->respond)($this->candidate, 'confirm', 1, ['slot' => 0])->assertSessionHasNoErrors();
    $this->get($center)->assertOk()->assertSee('0 open');
});

test('accepted candidates can choose an offered time and both parties can download the private appointment', function () {
    $this->get($this->index)->assertRedirect(route('login'));
    $this->actingAs($this->owner)->get(route('employer.pipeline.index'))->assertOk()->assertSee($this->schedule);
    $this->get(route('employer.pipeline.show', $this->card))->assertSee('Schedule interview');
    $this->get($this->schedule)->assertOk()->assertSee('Send invitation');
    ($this->invite)();
    expect($this->meeting->slots)->toBe(['2027-01-06 15:00:00', '2027-01-07 17:00:00']);
    $this->get($this->index)->assertSee('Sam Hill')->assertSee($this->url);
    $this->get($this->url)->assertOk()->assertSee('Offer new times')->assertDontSee('Confirm time');
    $this->get($this->calendar)->assertNotFound();
    $this->postJson($this->schedule, $this->data)->assertJsonValidationErrors('slots');
    $this->deleteJson(route('employer.pipeline.remove', $this->card), ['revision' => 1])->assertJsonValidationErrors('entry');
    $this->actingAs($this->candidate)->get($this->index)->assertOk()->assertSee('Summit Motors')->assertDontSee('Private internal note');
    $this->get($this->url)->assertOk()->assertSee('Confirm time')->assertSee('8:00 AM MST')->assertDontSee('Private internal note')->assertDontSee($this->owner->email)->assertHeader('Referrer-Policy', 'no-referrer');
    ($this->respond)($this->candidate, 'confirm', 1, ['slot' => 2])->assertJsonValidationErrors('slot');
    ($this->respond)($this->candidate, 'confirm', 1, ['slot' => 0])->assertRedirect($this->url);
    expect($this->meeting->refresh()->starts_at->toDateTimeString())->toBe('2027-01-06 15:00:00')
        ->and($this->card->refresh()->stage)->toBe(HiringStage::Interested)
        ->and(DB::table('interviews')->value('location'))->not->toContain('secret');
    $this->assertDatabaseCount('job_applications', 0);
    foreach ([$this->owner, $this->candidate] as $person) {
        $this->actingAs($person)->get($this->url)->assertSee('Confirmed appointment')->assertSee($this->calendar);
        $this->get($this->calendar)->assertOk()->assertDownload()->assertSee('DTSTART:20270106T150000Z')->assertSee('DTEND:20270106T154500Z')
            ->assertSee('LOCATION:https://meet.example.com/secret')->assertDontSee('Private internal note');
    }
});

test('a cancelled contact interview can be requested again only while it is the latest round', function () {
    ($this->invite)();
    ($this->respond)($this->owner, 'cancel', 1)->assertRedirect();
    $this->get(route('employer.pipeline.index'))->assertOk()->assertSee('Reschedule interview');
    $this->get($this->url)->assertSee('Reschedule interview');
    $this->actingAs($this->candidate)->get($this->url)->assertSee('Request reschedule');
    $old = $this->url;
    ($this->invite)();
    $this->actingAs($this->candidate)->patchJson($old, ['action' => 'request', 'revision' => 2])->assertJsonValidationErrors('revision');
    $this->get($old)->assertDontSee('Request reschedule');
});

test('changes require fresh approval and keep the existing booking until confirmation', function () {
    ($this->invite)();
    ($this->respond)($this->candidate, 'confirm', 1, ['slot' => 0])->assertRedirect();
    ($this->respond)($this->candidate, 'request', 2)->assertRedirect();
    ($this->respond)($this->owner, 'offer', 2, ['slots' => ['2027-01-08T11:30']])->assertJsonValidationErrors('revision');
    ($this->respond)($this->owner, 'offer', 3, ['slots' => ['2027-01-08T11:30']])->assertRedirect();
    $this->get($this->calendar)->assertSee('DTSTART:20270106T150000Z');
    $this->actingAs($this->candidate)->get($this->url)->assertSee('Replacement times')->assertSee('Confirmed appointment');
    ($this->respond)($this->candidate, 'confirm', 4, ['slot' => 0])->assertRedirect();
    $this->get($this->calendar)->assertSee('DTSTART:20270108T183000Z')->assertSee('SEQUENCE:5');
    ($this->respond)($this->candidate, 'cancel', 5)->assertRedirect();
    $this->get($this->calendar)->assertNotFound();
    $this->get($this->index.'?view=past')->assertSee('Cancelled');
    ($this->respond)($this->owner, 'offer', 6, ['slots' => ['2027-01-10T09:00']])->assertJsonValidationErrors('revision');
    ($this->invite)();
    ($this->respond)($this->candidate, 'decline', 1)->assertRedirect();
    $this->get($this->url)->assertSee('Declined')->assertDontSee('meet.example.com');
    ($this->invite)();
    ($this->respond)($this->owner, 'cancel', 1)->assertRedirect();
    $this->deleteJson(route('employer.pipeline.remove', $this->card), ['revision' => 1])->assertOk();
    $this->actingAs($this->candidate)->get($this->url)->assertOk()->assertSee('Cancelled');
});

test('invitations require the correct employer, an accepted connection at this company and current visibility', function () {
    $other = User::factory()->create()->assignRole('employer');
    $this->actingAs($other)->postJson($this->schedule, $this->data)->assertNotFound();
    $this->actingAs($this->candidate)->postJson($this->schedule, $this->data)->assertForbidden();
    $otherCompany = Employer::factory()->active()->for($this->owner)->create();
    $this->actingAs($this->owner)->postJson(route('interviews.store', ($this->position)($otherCompany, $this->profile)), $this->data)->assertNotFound();
    $this->contact->forceFill(['status' => 'pending'])->save();
    $this->postJson($this->schedule, $this->data)->assertNotFound();
    $this->contact->forceFill(['status' => 'accepted'])->save();
    ($this->invite)();
    $this->actingAs($other)->get($this->url)->assertNotFound();
    ($this->respond)($other, 'cancel', 1)->assertNotFound();
    ($this->respond)($this->owner, 'confirm', 1, ['slot' => 0])->assertForbidden();
    ($this->respond)($this->candidate, 'offer', 1)->assertForbidden();
    ($this->respond)($this->candidate, 'confirm', 1, ['slot' => 0])->assertRedirect();
    foreach ([[$this->contact, 'status', 'blocked'], [$this->profile, 'visibility', 'private'], [$this->company, 'status', 'suspended'], [$this->candidate, 'status', 'banned'], [$this->company, 'user_id', $other->id]] as [$model,$field,$value]) {
        $previous = $model->$field;
        $model->forceFill([$field => $value])->save();
        $this->actingAs($this->owner)->get($this->index)->assertOk()->assertDontSee('Sam Hill');
        $this->get($this->url)->assertNotFound();
        $this->get($this->calendar)->assertNotFound();
        ($this->respond)($this->owner, 'cancel', 2)->assertNotFound();
        $model->forceFill([$field => $previous])->save();
    }
    $this->card->listing->delete();
    $this->get($this->url)->assertNotFound();
});

test('time validation rejects DST gaps, ambiguous times and out-of-range dates', function () {
    $this->actingAs($this->owner);
    foreach (['2027-03-14T02:15', '2027-11-07T01:30', '2027-01-01T12:00', '2026-02-31T09:00', '2028-06-01T11:00'] as $time) {
        $this->postJson($this->schedule, ['slots' => [$time]] + $this->data)->assertJsonValidationErrors('slots.0');
    }
});

test('interview validation rejects invalid options and expired slots', function () {
    $this->actingAs($this->owner);
    foreach ([['slots' => []], ['slots' => array_fill(0, 4, '2027-02-01T12:00')], ['slots' => array_fill(0, 2, '2027-02-01T12:00')], ['location' => 'http://example.org'], ['location' => 'https://localhost'], ['duration' => 100], ['timezone' => 'Bad/Zone']] as $input) {
        $this->postJson($this->schedule, $input + $this->data)->assertUnprocessable();
    }
    ($this->invite)();
    $this->travelTo(CarbonImmutable::parse('2027-01-06 16:00:00', 'UTC'));
    ($this->respond)($this->candidate, 'confirm', 1, ['slot' => 0])->assertJsonValidationErrors('slot');
    $this->get($this->url)->assertDontSee('8:00 AM MST')->assertSee('10:00 AM MST');
    $this->travel(2)->days();
    ($this->respond)($this->candidate, 'confirm', 1, ['slot' => 1])->assertJsonValidationErrors('revision');
    $this->get($this->index.'?view=past')->assertSee('Expired');
});

test('conflicting bookings across positions and employers are rejected, adjacent slots are allowed', function () {
    ($this->invite)();
    ($this->respond)($this->candidate, 'confirm', 1, ['slot' => 0])->assertRedirect();
    $second = ($this->position)($this->company, $this->profile);
    $this->actingAs($this->owner)->postJson(route('interviews.store', $second), $this->data)->assertJsonValidationErrors('slots');
    $this->owner = User::factory()->create()->assignRole('employer');
    $company = Employer::factory()->active()->for($this->owner)->create();
    $this->schedule = route('interviews.store', ($this->position)($company, $this->profile));
    $thread = ContactRequest::forceCreate(['candidate_profile_id' => $this->profile->id, 'sender_id' => $this->owner->id, 'employer_id' => $company->id, 'introduction' => 'Welcome', 'status' => 'accepted']);
    $this->data = ['contact' => $thread->id, 'slots' => ['2027-01-06T08:15', '2027-01-06T08:45']] + $this->data;
    ($this->invite)();
    ($this->respond)($this->candidate, 'confirm', 1, ['slot' => 0])->assertJsonValidationErrors('slots');
    ($this->respond)($this->candidate, 'confirm', 1, ['slot' => 1])->assertRedirect();
});

test('notices omit meeting data, respect preferences and skip obsolete emails', function () {
    ($this->invite)();
    $notice = $this->candidate->notifications()->where('topic', 'interviews')->sole();
    expect(json_encode($notice->data))->not->toContain('secret', 'Summit', 'Sam Hill');
    $this->owner->forceFill(['notification_preferences' => ['interviews' => ['mail' => false, 'inbox' => false]]])->save();
    ($this->respond)($this->candidate, 'request', 1)->assertRedirect();
    expect($this->owner->notifications()->where('topic', 'interviews')->count())->toBe(0);
    (new DeliverNotice($notice->id))->handle();
    expect($notice->refresh()->mail_status)->toBe('skipped');
    ($this->respond)($this->owner, 'offer', 2, ['slots' => ['2027-01-11T11:00']])->assertRedirect();
    $latest = $this->candidate->notifications()->where('topic', 'interviews')->latest('id')->first();
    (new DeliverNotice($latest->id))->handle();
    Notification::assertSentTo($this->candidate, PortalNotice::class, fn ($n) => $n->toMail($this->candidate)->actionUrl === $this->url);
});

test('a sending pause prevents outreach and a read only employer cannot change the appointment', function () {
    $pause = MessageReport::forceCreate(['sender_id' => $this->owner->id, 'sent_at' => now(), 'evidence' => 'test', 'reason' => 'spam', 'restricted_until' => now()->addDay()]);
    $this->actingAs($this->owner)->postJson($this->schedule, $this->data)->assertJsonValidationErrors('action');
    $pause->delete();
    ($this->invite)();
    $this->owner->roles()->first()->revokePermissionTo('applications.own.update');
    $this->actingAs($this->owner->fresh())->get($this->url)->assertOk()->assertDontSee('Cancel interview');
    ($this->respond)($this->owner->fresh(), 'cancel', 1)->assertForbidden();
});

test('phone and onsite bookings support single options, escaped calendar fields and summer time', function ($format, $location) {
    $this->data = ['slots' => ['2027-07-15T08:00', '', ''], 'format' => $format, 'location' => $location] + $this->data;
    ($this->invite)();
    $this->actingAs($this->candidate)->get($this->url)->assertOk()->assertSee($location)->assertSee('8:00 AM MDT');
    ($this->respond)($this->candidate, 'confirm', 1, ['slot' => 0])->assertRedirect();
    $ical = $this->get($this->calendar)->assertOk()->assertSee('DTSTART:20270715T140000Z')->getContent();
    $lines = explode("\r\n", $ical);
    foreach ($lines as $line) {
        expect(strlen($line))->toBeLessThanOrEqual(75)->and(mb_check_encoding($line, 'UTF-8'))->toBeTrue();
    }
    expect(str_replace("\r\n ", '', $ical))->toContain('LOCATION:'.strtr($location, [',' => '\,', ';' => '\;']));
    $this->travelTo(CarbonImmutable::parse('2027-07-15 14:15', 'UTC'));
    $this->get($this->url)->assertSee('In progress')->assertDontSee('Cancel interview');
    $this->travel(31)->minutes();
    $this->get($this->calendar)->assertNotFound();
    $this->get($this->index.'?view=past')->assertSee('Past interview');
})->with([
    ['phone', 'Call (303) 555-0100, extension 8'],
    ['onsite', '123 Main St, Denver; ask for André at the service desk near the showroom entrance.'],
]);

test('candidate access to video links begins at confirmation and ends with the connection', function () {
    ($this->invite)();
    $this->actingAs($this->candidate)->get($this->url)->assertDontSee($this->data['location']);
    ($this->respond)($this->candidate, 'confirm', 1, ['slot' => 0])->assertRedirect();
    $this->get($this->url)->assertSee($this->data['location']);
    $notice = $this->owner->notifications()->where('topic', 'interviews')->sole();
    $this->contact->forceFill(['status' => 'closed'])->save();
    $this->get($this->calendar)->assertNotFound();
    $this->get($this->url)->assertNotFound();
    (new DeliverNotice($notice->id))->handle();
    expect($notice->refresh()->mail_status)->toBe('skipped');
});

test('pipeline rounds share history and require fresh interviewer consent each round', function () {
    $person = User::factory()->create()->assignRole('employer');
    $seat = $this->company->hiringMembers()->forceCreate(['owner_id' => $this->owner->id, 'user_id' => $person->id,
        'role' => 'recruiter', 'accepted_at' => now(), 'expires_at' => now()->addDay()]);
    $this->data['seat'] = $seat->id;
    ($this->invite)();
    $first = $this->meeting;
    $manage = route('interviews.manage', $first);
    $this->actingAs($this->candidate)->patchJson($manage, ['action' => 'approve', 'version' => 1, 'revision' => 1])->assertRedirect();
    $this->actingAs($person)->get(route('interviews.brief', $first))->assertNotFound();
    ($this->respond)($this->candidate, 'confirm', 1, ['slot' => 0])->assertRedirect();
    $this->actingAs($person)->get(route('interviews.brief', $first))->assertOk()->assertDontSee('Sam Hill');
    $this->travelTo(CarbonImmutable::parse('2027-01-06 16:00 UTC'));
    $this->get(route('interviews.brief', $first))->assertNotFound();
    $this->actingAs($this->owner)->get($this->schedule)->assertRedirect($this->url);
    $this->patchJson($manage, ['action' => 'attendance', 'attendance' => 'completed', 'version' => 2, 'revision' => 2])->assertRedirect();
    $this->data['previous'] = $first->id;
    $this->data['slots'] = ['2027-01-08T11:00'];
    ($this->invite)();
    expect($this->meeting->round_number)->toBe(2)->and($this->meeting->interviewer_approved_at)->toBeNull();
    $this->get($this->url)->assertSee(route('interviews.show', $first));
});

test('pipeline feedback follows the original connection and stays separate for each round', function () {
    ($this->invite)();
    $first = $this->meeting;
    $feedback = ['action' => 'submit', 'revision' => 0, 'recommendation' => 'hold',
        'ratings' => ['skills' => 4, 'experience' => 2, 'problem_solving' => 3, 'communication' => 3, 'teamwork' => 0]];
    foreach ([1, 2] as $round) {
        ($this->respond)($this->candidate, 'confirm', 1, ['slot' => 0])->assertRedirect();
        $this->travelTo($this->meeting->refresh()->active_until->addMinute());
        $this->actingAs($this->owner)->patchJson(route('interviews.manage', $this->meeting),
            ['action' => 'attendance', 'attendance' => 'completed', 'version' => 1, 'revision' => 2])->assertRedirect();
        $url = route('interviews.scorecards.show', $this->meeting);
        $this->putJson($url, $feedback + ['notes' => "Evidence from round $round"])->assertRedirect();
        if ($round === 1) {
            $this->data['previous'] = $first->id;
            $this->data['slots'] = ['2027-01-08T11:00'];
            ($this->invite)();
        }
    }
    $this->get($url)->assertOk()->assertSee('Evidence from round 1')->assertSee('Evidence from round 2');
    expect($this->card->refresh()->stage)->toBe(HiringStage::Interested);
    $this->contact->forceFill(['status' => 'blocked'])->save();
    $this->get($url)->assertNotFound();
    $this->get(route('interviews.scorecards.index'))->assertDontSee($url);
});
