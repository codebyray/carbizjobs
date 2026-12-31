<?php

use App\Jobs\DeliverNotice;
use App\Models\ApplicationSubmission;
use App\Models\Employer;
use App\Models\Interview;
use App\Models\InterviewScorecard;
use App\Models\JobListing;
use App\Models\User;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Notification::fake();
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->company = Employer::factory()->active()->for($this->owner)->create();
    $job = JobListing::factory()->published()->for($this->company)->create([
        'workplace' => 'remote', 'city' => null, 'state_code' => null, 'zip_code' => null,
    ]);
    $this->candidate = User::factory()->create()->assignRole('candidate');
    $this->recruiter = User::factory()->create()->assignRole('employer');
    $this->seat = $this->company->hiringMembers()->forceCreate([
        'owner_id' => $this->owner->id, 'user_id' => $this->recruiter->id,
        'role' => 'recruiter', 'accepted_at' => now()->subDays(3), 'expires_at' => now()->addDay(),
    ]);
    $this->application = ApplicationSubmission::forceCreate([
        'owner_id' => $this->owner->id, 'user_id' => $this->candidate->id, 'job_listing_id' => $job->id,
        'applicant' => ['name' => 'Alex Applicant'], 'company_name' => 'Confidential', 'job_title' => $job->title,
        'invited_at' => now()->subDays(3), 'invitation' => 'video', 'replied_at' => now()->subDays(2), 'interview_reply' => 'interested',
    ]);
    $this->meeting = Interview::forceCreate([
        'application_submission_id' => $this->application->id, 'job_listing_id' => $job->id,
        'interviewer_id' => $this->seat->id, 'interviewer_approved_at' => now()->subDay(),
        'starts_at' => now()->subHours(2), 'active_until' => now()->subHour(), 'duration' => 60,
        'timezone' => 'America/Denver', 'format' => 'video', 'location' => 'https://meet.example.com/private',
        'slots' => [], 'status' => 'confirmed', 'preparation' => 'Owner preparation',
    ]);
    $this->url = route('interviews.scorecards.show', $this->meeting);
    $this->queue = route('interviews.scorecards.index');
    $this->feedback = [
        'action' => 'submit', 'revision' => 0, 'recommendation' => 'hire', 'strengths' => 'Accurate voltage checks',
        'ratings' => ['skills' => 5, 'experience' => 4, 'problem_solving' => 3, 'communication' => 0, 'teamwork' => 0],
    ];
    $this->record = fn ($outcome = 'completed') => $this->actingAs($this->owner)
        ->patchJson(route('interviews.manage', $this->meeting), [
            'version' => $this->meeting->refresh()->management_revision, 'revision' => $this->meeting->revision,
            'action' => 'attendance', 'attendance' => $outcome,
        ]);
});

test('recruiting timeline links submitted scorecards and excludes drafts and private feedback', function () {
    ($this->record)()->assertRedirect();
    $url = route('employer.applicants.record', $this->application).'?tab=activity';
    $this->actingAs($this->recruiter)->putJson($this->url, ['action' => 'draft'] + $this->feedback)->assertRedirect();
    $this->actingAs($this->owner)->get($url)->assertOk()->assertSee('Attendance recorded · Completed')
        ->assertDontSee('Scorecard submitted')->assertDontSee('Owner preparation');
    $this->actingAs($this->recruiter)->putJson($this->url, ['revision' => 1] + $this->feedback)->assertRedirect();
    $this->actingAs($this->owner)->get($url.'&type=feedback')->assertOk()->assertSee('Scorecard submitted')
        ->assertSee($this->url)->assertDontSee('Accurate voltage checks')->assertDontSee('Attendance recorded');
});

test('only completed appointments can be scored and submitted cards lock attendance', function () {
    foreach ([null, 'no_show', 'cancelled'] as $outcome) {
        if ($outcome) {
            ($this->record)($outcome)->assertRedirect();
        }
        $this->actingAs($this->owner)->get($this->url)->assertNotFound();
        $this->putJson($this->url, $this->feedback)->assertNotFound();
        $this->actingAs($this->recruiter)->get($this->queue)->assertOk()->assertDontSee($this->url);
    }
    ($this->record)()->assertRedirect();
    $this->get(route('interviews.show', $this->meeting))->assertSee($this->url);
    $this->get($this->queue.'?view=pending')->assertOk()->assertSee('Alex Applicant')->assertSee($this->url);
    $this->putJson($this->url, $this->feedback)->assertRedirect($this->url);
    $this->get($this->queue.'?view=pending')->assertDontSee($this->url);
    $this->get($this->queue.'?view=submitted')->assertSee($this->url);
    ($this->record)('no_show')->assertJsonValidationErrors('attendance');
    expect($this->meeting->refresh()->attendance)->toBe('completed')
        ->and($this->application->refresh()->rejected_at)->toBeNull()
        ->and($this->candidate->notifications()->count())->toBe(0);
});

test('drafts are private, encrypted, versioned and never silently overwrite a submission', function () {
    ($this->record)();
    $draft = ['action' => 'draft', 'revision' => 0, 'ratings' => ['experience' => '3'], 'notes' => 'Private draft detail'];
    $this->actingAs($this->recruiter)->putJson($this->url, $draft)->assertRedirect($this->url);
    $this->get($this->url)->assertOk()->assertSee('Private draft detail')->assertDontSee('Owner preparation')
        ->assertDontSee('Alex Applicant')->assertDontSee('meet.example.com/private');
    $this->get($this->queue)->assertSee('Private draft')->assertDontSee('Alex Applicant');
    $card = InterviewScorecard::sole();
    expect($card->feedback['ratings'])->toBe(['experience' => 3])
        ->and($card->getRawOriginal('feedback'))->not->toContain('Private draft detail')
        ->and($card->toArray())->not->toHaveKey('feedback');
    $this->actingAs($this->owner)->get($this->url)->assertOk()->assertDontSee('Private draft detail');
    expect($this->owner->notifications()->count())->toBe(0);
    $this->actingAs($this->recruiter)->putJson($this->url, $this->feedback)->assertJsonValidationErrors('revision');
    $this->putJson($this->url, ['revision' => 1, 'reviewer_id' => $this->owner->id] + $this->feedback)->assertRedirect();
    $this->putJson($this->url, ['revision' => 2] + $draft)->assertJsonValidationErrors('revision');
    expect(InterviewScorecard::sole()->reviewer_id)->toBe($this->recruiter->id)
        ->and($card->refresh()->average())->toBe(4.0)
        ->and($card->submitted_at)->not->toBeNull();
    $this->get($this->url)->assertSee('Your submitted feedback')->assertDontSee('Submit feedback');
    $this->actingAs($this->owner)->get($this->url)->assertSee('Accurate voltage checks');
});

test('a reviewer sees their own card and the owner can compare submitted scores excluding unassessed skills', function () {
    ($this->record)();
    $this->putJson($this->url, $this->feedback)->assertRedirect();
    $this->actingAs($this->recruiter)->get($this->url)->assertDontSee('Accurate voltage checks');
    $other = $this->feedback;
    $other['ratings']['skills'] = 2;
    $other['ratings']['communication'] = 5;
    $other['strengths'] = 'Explained <script>repair</script> clearly';
    $this->putJson($this->url, $other)->assertRedirect();
    $this->get($this->url)->assertDontSee('Accurate voltage checks')->assertDontSee('Round averages');
    $this->get($this->queue)->assertOk()->assertDontSee('2 scorecards submitted');
    $this->actingAs($this->owner)->get($this->queue)->assertOk()->assertSee('2 scorecards submitted');
    $this->get($this->url)->assertOk()->assertSee('Round averages')
        ->assertSee('3.5 / 5')->assertSee('5.0 / 5')->assertSee('N/A')
        ->assertSee($other['strengths'])->assertDontSee('<script>repair</script>', false);
    $request = $this->recruiter->notifications()->sole();
    (new DeliverNotice($request->id))->handle();
    expect($request->refresh()->mail_status)->toBe('skipped');
    $notice = $this->owner->notifications()->sole();
    expect(json_encode($notice->data))->not->toContain('Accurate voltage', 'repair', 'Alex Applicant', 'meet.example.com');
    (new DeliverNotice($notice->id))->handle();
    expect($notice->refresh()->mail_status)->toBe('sent');
});

test('the candidate, unrelated employers and unapproved recruiters cannot view or submit feedback', function () {
    $this->meeting->forceFill(['interviewer_approved_at' => null])->save();
    ($this->record)();
    $this->putJson($this->url, $this->feedback)->assertRedirect();
    $this->actingAs($this->candidate)->get($this->url)->assertForbidden();
    $this->putJson($this->url, $this->feedback)->assertForbidden();
    $this->get(route('interviews.show', $this->meeting))->assertOk()->assertDontSee('Accurate voltage checks')->assertDontSee($this->url);
    foreach ([$this->recruiter, User::factory()->create()->assignRole('employer')] as $other) {
        $this->actingAs($other)->get($this->url)->assertNotFound();
        $this->putJson($this->url, $this->feedback)->assertNotFound();
        $this->get($this->queue)->assertDontSee($this->url);
    }
    expect($this->recruiter->notifications()->count())->toBe(0);
});

test('a removed interviewer loses scorecard access and their queued request is dropped', function () {
    ($this->record)();
    $notice = $this->recruiter->notifications()->sole();
    $this->actingAs($this->recruiter)->get($this->url)->assertOk();
    $this->get(route('interviews.brief', $this->meeting))->assertNotFound();
    $this->get(route('interviews.show', $this->meeting))->assertNotFound();
    $this->seat->releaseAssignments($this->owner);
    $this->get($this->url)->assertNotFound();
    $this->putJson($this->url, $this->feedback)->assertNotFound();
    (new DeliverNotice($notice->id))->handle();
    expect($notice->refresh()->mail_status)->toBe('skipped');
});

test('application withdrawal closes the scorecard and cancels undelivered feedback notices', function () {
    ($this->record)();
    $this->actingAs($this->recruiter)->putJson($this->url, $this->feedback)->assertRedirect();
    $notice = $this->owner->notifications()->sole();
    $this->actingAs($this->candidate)->patch(route('candidate.submissions.withdraw', $this->application))->assertSessionHasNoErrors();
    foreach ([$this->recruiter, $this->owner] as $person) {
        $this->actingAs($person)->get($this->url)->assertNotFound();
        $this->get($this->queue)->assertDontSee($this->url);
    }
    (new DeliverNotice($notice->id))->handle();
    expect($notice->refresh()->mail_status)->toBe('skipped');
});

test('final feedback requires scored evidence, complete valid ratings and a recommendation', function () {
    ($this->record)();
    $ratings = $this->feedback['ratings'];
    foreach ([
        ['ratings', array_fill_keys(array_keys($ratings), 0), 'ratings'],
        ['ratings', ['personal' => 3] + $ratings, 'ratings'],
        ['ratings', ['skills' => 6] + $ratings, 'ratings.skills'],
        ['ratings', ['skills' => 2], 'ratings.communication'],
        ['recommendation', 'automatic_offer', 'recommendation'],
        ['strengths', null, 'notes'],
        ['concerns', str_repeat('x', 2001), 'concerns'],
    ] as [$field, $value, $error]) {
        $this->putJson($this->url, [$field => $value] + $this->feedback)->assertJsonValidationErrors($error);
    }
    $this->assertDatabaseCount('interview_scorecards', 0);
});

test('role and seat changes are enforced before viewing or posting a review', function () {
    ($this->record)();
    $this->seat->forceFill(['role' => 'viewer'])->save();
    $this->actingAs($this->recruiter)->get($this->queue)->assertDontSee($this->url);
    $this->putJson($this->url, $this->feedback)->assertNotFound();
    $this->owner->roles()->first()->revokePermissionTo('applications.own.update');
    $this->actingAs($this->owner->refresh())->get($this->url)->assertOk()->assertDontSee('Submit feedback');
    $this->putJson($this->url, $this->feedback)->assertForbidden();
    $this->assertDatabaseCount('interview_scorecards', 0);
});

test('correcting attendance closes drafts without making them visible to another reviewer', function () {
    ($this->record)();
    $this->actingAs($this->recruiter)->putJson($this->url, ['action' => 'draft'] + $this->feedback)->assertRedirect();
    ($this->record)('no_show')->assertRedirect();
    $this->get($this->url)->assertNotFound();
    $this->actingAs($this->recruiter)->putJson($this->url, ['revision' => 1] + $this->feedback)->assertNotFound();
    ($this->record)()->assertRedirect();
    $this->get($this->url)->assertDontSee('Accurate voltage checks');
    $this->actingAs($this->recruiter)->get($this->url)->assertSee('Accurate voltage checks');
    expect($this->recruiter->notifications()->count())->toBe(1);
});
