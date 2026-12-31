<?php

use App\Enums\LinkType;
use App\Models\ApplicationSubmission;
use App\Models\CalendarConnection;
use App\Models\Employer;
use App\Models\Interview;
use App\Models\InterviewAvailability;
use App\Models\JobListing;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Notification::fake();
    $this->travelTo(CarbonImmutable::parse('2027-01-04 14:00:00', 'UTC'));
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->candidate = User::factory()->create()->assignRole('candidate');
    $this->company = Employer::factory()->active()->for($this->owner)->create();
    $this->submission = function ($person) {
        $job = JobListing::factory()->published()->for($this->company)->create([
            'workplace' => 'remote', 'city' => null, 'zip_code' => null, 'state_code' => null, 'link_type' => LinkType::OnSite,
        ]);

        return ApplicationSubmission::forceCreate([
            'job_listing_id' => $job->id, 'owner_id' => $this->owner->id, 'user_id' => $person->id,
            'job_title' => 'Lead technician', 'company_name' => 'Auto Service', 'applicant' => ['name' => $person->name, 'email' => $person->email],
            'invitation' => 'video', 'invited_at' => now(), 'interview_reply' => 'interested', 'replied_at' => now(),
        ]);
    };
    $this->entry = ($this->submission)($this->candidate);
    $this->prefs = ['revision' => 0, 'enabled' => 1, 'timezone' => 'America/Denver', 'buffer' => 15, 'notice' => 24,
        'hours' => [3 => [['start' => '09:00', 'end' => '11:00']]], 'exceptions' => ['2027-01-13']];
    $this->save = fn ($user, $changes = []) => $this->actingAs($user)->putJson(route('interviews.availability.update'), $changes + $this->prefs);
    $this->invite = fn ($entry) => $this->actingAs($this->owner)->postJson(route('interviews.application.store', $entry), [
        'mode' => 'availability', 'duration' => 30, 'format' => 'video', 'location' => 'https://meet.example.com/private',
    ]);
    $this->book = fn ($user, $meeting, $slot, $revision = 1) => $this->actingAs($user)->patchJson(route('interviews.update', $meeting),
        ['action' => 'confirm', 'revision' => $revision, 'slot' => $slot]);
});

test('external busy periods respect the host buffer and a fresh check prevents double booking', function () {
    config(['services.calendars.google' => ['client_id' => 'id', 'client_secret' => 'secret']]);
    CalendarConnection::forceCreate([
        'user_id' => $this->owner->id, 'provider' => 'google', 'access_token' => 'test-google',
        'refresh_token' => 'refresh', 'expires_at' => now()->addHour(),
    ]);
    $busy = fn ($end) => ['calendars' => ['primary' => ['busy' => [['start' => '2027-01-06T15:00:00Z', 'end' => $end]]]]];
    Http::fakeSequence()->push($busy('2027-01-06T16:15:00Z'))
        ->push($busy('2027-01-06T16:15:00Z'))->push($busy('2027-01-06T16:40:00Z'))
        ->push($busy('2027-01-06T16:40:00Z'));
    ($this->save)($this->owner)->assertRedirect();
    ($this->invite)($this->entry)->assertRedirect();
    $meeting = Interview::sole();
    expect($meeting->slots)->toHaveCount(5)->and($meeting->slots[0])->toBe('2027-01-06 16:30:00');
    $this->actingAs($this->candidate)->get(route('interviews.show', $meeting))
        ->assertViewHas('choices', fn ($slots) => count($slots) === 5);
    ($this->book)($this->candidate, $meeting, 0)->assertJsonValidationErrors('calendar');
    expect($meeting->refresh()->starts_at)->toBeNull()->and($meeting->revision)->toBe(1);
    ($this->book)($this->candidate, $meeting, 2)->assertRedirect();
    expect($meeting->refresh()->starts_at->toDateTimeString())->toBe('2027-01-06 17:00:00');
    Http::assertSentCount(4);
});

test('a candidate calendar narrows only their own view and retains original slot indexes', function () {
    config(['services.calendars.google' => ['client_id' => 'id', 'client_secret' => 'secret']]);
    CalendarConnection::forceCreate([
        'user_id' => $this->candidate->id, 'provider' => 'google', 'access_token' => 'test-google',
        'refresh_token' => 'refresh', 'expires_at' => now()->addHour(),
    ]);
    Http::fake(['https://www.googleapis.com/*' => Http::response([
        'calendars' => ['primary' => ['busy' => [['start' => '2027-01-06T16:00:00Z', 'end' => '2027-01-06T17:00:00Z']]]],
    ])]);
    ($this->save)($this->owner);
    ($this->invite)($this->entry)->assertRedirect();
    $meeting = Interview::sole();
    $url = route('interviews.show', $meeting);
    $this->get($url)->assertViewHas('choices', fn ($slots) => count($slots) === 7);
    Http::assertNothingSent();
    $this->actingAs($this->candidate)->get($url)->assertViewHas('choices', fn ($slots) => array_keys($slots) === [4, 5, 6]);
    ($this->book)($this->candidate, $meeting, 1)->assertJsonValidationErrors('calendar');
    ($this->book)($this->candidate, $meeting, 4)->assertRedirect();
});

test('availability is opt in, versioned, validated and scoped to the signed in participant', function () {
    $this->get(route('interviews.availability'))->assertRedirect();
    ($this->invite)($this->entry)->assertJsonValidationErrors('mode');
    ($this->save)($this->owner, ['hours' => []])->assertJsonValidationErrors('hours');
    ($this->save)($this->owner, ['hours' => [1 => [['start' => '09:00', 'end' => '12:00'], ['start' => '11:30', 'end' => '16:00']]]])->assertJsonValidationErrors('hours');
    ($this->save)($this->owner, ['timezone' => 'Europe/London', 'buffer' => -1, 'notice' => 99, 'exceptions' => ['2027-02-30']])
        ->assertJsonValidationErrors(['timezone', 'buffer', 'notice', 'exceptions.0']);
    ($this->save)($this->owner, ['user_id' => $this->candidate->id])->assertRedirect();
    ($this->save)($this->owner)->assertJsonValidationErrors('revision');
    expect(InterviewAvailability::sole()->user_id)->toBe($this->owner->id);
    $this->get(route('interviews.availability'))->assertOk()->assertSee('2027-01-13');
    $this->actingAs($this->candidate)->get(route('interviews.availability'))->assertOk()->assertDontSee('2027-01-13');
    $this->candidate->roles()->first()->revokePermissionTo('applications.own.update');
    ($this->save)($this->candidate->fresh())->assertForbidden();
});

test('only an invited candidate can book an available time and private preferences do not change the host view', function () {
    ($this->save)($this->owner)->assertRedirect();
    ($this->save)($this->candidate, ['timezone' => 'America/New_York', 'hours' => [3 => [['start' => '12:00', 'end' => '12:45']]]])->assertRedirect();
    ($this->invite)($this->entry)->assertRedirect();
    $meeting = Interview::sole();
    expect($meeting->slots)->toHaveCount(7)->and($meeting->slots[0])->toBe('2027-01-06 16:00:00')
        ->and($meeting->active_until->toDateTimeString())->toBe('2027-01-05 17:30:00');
    $url = route('interviews.show', $meeting);
    $this->get($url)->assertOk()->assertSee('9:00 AM MST')->assertViewHas('choices', fn ($choices) => count($choices) === 7);
    ($this->book)($this->owner, $meeting, 4)->assertForbidden();
    ($this->book)(User::factory()->create()->assignRole('candidate'), $meeting, 4)->assertNotFound();
    $this->actingAs($this->candidate)->get(route('candidate.actions.index'))->assertSee('Choose interview time');
    $this->get($url)->assertOk()->assertSee('12:00 PM EST')->assertDontSee('meet.example.com/private')
        ->assertViewHas('choices', fn ($choices) => array_keys($choices) === [4, 5]);
    ($this->book)($this->candidate, $meeting, 0)->assertJsonValidationErrors('slot');
    ($this->book)($this->candidate, $meeting, 5)->assertRedirect();
    ($this->book)($this->candidate, $meeting, 4)->assertJsonValidationErrors('revision');
    expect($meeting->refresh()->starts_at->toDateTimeString())->toBe('2027-01-06 17:15:00')
        ->and($meeting->booking_until)->toBeNull();
    $this->get(route('interviews.calendar', $meeting))->assertSee('DTSTART:20270106T171500Z');
    $this->get(route('candidate.actions.index'))->assertDontSee('Choose interview time');
    $this->get(route('candidate.submissions.show', $this->entry))->assertSee('Interview confirmed');
});

test('an additional interviewer only narrows the available times after candidate approval', function () {
    $person = User::factory()->create()->assignRole('employer');
    $seat = $this->company->hiringMembers()->forceCreate([
        'owner_id' => $this->owner->id, 'user_id' => $person->id,
        'role' => 'recruiter', 'accepted_at' => now(), 'expires_at' => now()->addDay(),
    ]);
    ($this->save)($this->owner)->assertRedirect();
    ($this->save)($person, ['hours' => [3 => [['start' => '10:00', 'end' => '11:00']]]])->assertRedirect();
    $this->actingAs($this->owner)->postJson(route('interviews.application.store', $this->entry), [
        'mode' => 'availability', 'duration' => 30, 'format' => 'video', 'location' => 'https://meet.example.com/private', 'seat' => $seat->id,
    ])->assertRedirect();
    $meeting = Interview::sole();
    $url = route('interviews.show', $meeting);
    $this->actingAs($person)->get($url)->assertNotFound();
    $this->actingAs($this->candidate)->get($url)->assertViewHas('choices', fn ($slots) => count($slots) === 7);
    $this->patchJson(route('interviews.manage', $meeting), ['version' => 1, 'revision' => 1, 'action' => 'approve'])->assertRedirect();
    $this->get($url)->assertViewHas('choices', fn ($slots) => count($slots) === 3);
    ($this->book)($this->candidate, $meeting, 0)->assertJsonValidationErrors('slot');
    ($this->book)($this->candidate, $meeting, 4)->assertRedirect();
    $this->actingAs($person)->get(route('interviews.brief', $meeting))->assertOk();
});

test('overlapping invitations recheck both conflicts and the minimum gap before booking', function () {
    ($this->save)($this->owner);
    ($this->invite)($this->entry)->assertRedirect();
    $other = User::factory()->create()->assignRole('candidate');
    ($this->invite)(($this->submission)($other))->assertRedirect();
    [$first, $second] = Interview::orderBy('id')->get();
    ($this->book)($this->candidate, $first, 0)->assertRedirect();
    ($this->book)($other, $second, 0)->assertJsonValidationErrors('slot');
    ($this->book)($other, $second, 2)->assertJsonValidationErrors('slot');
    $this->get(route('interviews.show', $second))->assertViewHas('choices', fn ($slots) => array_keys($slots) === [3, 4, 5, 6]);
    ($this->book)($other, $second, 3)->assertRedirect();
});

test('changes can narrow open invitations and failed replacements preserve confirmed appointments', function () {
    ($this->save)($this->owner);
    ($this->invite)($this->entry)->assertRedirect();
    $meeting = Interview::sole();
    ($this->book)($this->candidate, $meeting, 0)->assertRedirect();
    $this->actingAs($this->owner)->patchJson(route('interviews.update', $meeting),
        ['revision' => 2, 'action' => 'offer', 'mode' => 'availability'])->assertRedirect();
    $meeting->refresh();
    expect($meeting->slots)->not->toContain('2027-01-06 16:00:00');
    ($this->save)($this->owner, ['revision' => 1, 'enabled' => 0])->assertRedirect();
    ($this->book)($this->candidate, $meeting, 0, 3)->assertJsonValidationErrors('slot');
    expect($meeting->refresh()->starts_at->toDateTimeString())->toBe('2027-01-06 16:00:00');
    ($this->save)($this->owner, ['revision' => 2, 'hours' => [3 => [['start' => '10:00', 'end' => '12:00']]]])->assertRedirect();
    ($this->book)($this->candidate, $meeting, 0, 3)->assertJsonValidationErrors('slot');
    ($this->book)($this->candidate, $meeting, 3, 3)->assertRedirect();
    expect($meeting->refresh()->starts_at->toDateTimeString())->toBe('2027-01-06 17:00:00');
});

test('recurring slots skip clock changes and expire with the minimum notice', function ($today, $exception) {
    $this->travelTo(CarbonImmutable::parse($today));
    ($this->save)($this->owner, ['timezone' => 'America/New_York', 'hours' => [7 => [['start' => '01:00', 'end' => '04:00']]], 'exceptions' => [$exception]])->assertRedirect();
    ($this->invite)($this->entry)->assertRedirect();
    $meeting = Interview::sole();
    foreach ($meeting->slots as $slot) {
        $start = CarbonImmutable::parse($slot, 'UTC')->setTimezone($meeting->timezone);
        expect($start->hour)->not->toBe($exception === '2027-03-21' ? 2 : 1);
    }
    $this->travelTo($meeting->booking_until->addMinute());
    ($this->book)($this->candidate, $meeting, 0)->assertJsonValidationErrors('revision');
})->with([['2027-03-10', '2027-03-21'], ['2027-11-04', '2027-11-14']]);
