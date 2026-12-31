<?php

use App\Enums\LinkType;
use App\Events\PortalChanged;
use App\Models\ApplicationSubmission;
use App\Models\Employer;
use App\Models\Interview;
use App\Models\JobListing;
use App\Models\JobOffer;
use App\Models\PipelineEntry;
use App\Models\User;
use App\Services\EmployerActions;
use Carbon\CarbonImmutable;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-08 14:00:00', 'UTC'));
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->actingAs($this->owner);
    $this->company = Employer::factory()->active()->for($this->owner)->create();
    $this->job = JobListing::factory()->published()->for($this->company)->create(['workplace' => 'remote', 'city' => null, 'zip_code' => null, 'state_code' => null, 'link_type' => LinkType::OnSite]);
    $this->center = route('employer.actions.index');
    $this->settings = route('employer.actions.deadlines');
    $this->live = route('live.state', PortalChanged::channel($this->owner));
    $this->apply = function ($name, $extra = []) {
        $user = User::factory()->create()->assignRole('candidate');

        return ApplicationSubmission::forceCreate($extra + [
            'job_listing_id' => $this->job->id, 'owner_id' => $this->owner->id, 'user_id' => $user->id,
            'job_title' => $this->job->title, 'company_name' => $this->company->name,
            'applicant' => ['name' => $name, 'email' => $user->email, 'experience' => 'Private background'],
        ]);
    };
});

test('the center prioritizes deadlines and preserves the original response clock after review', function () {
    $fresh = ($this->apply)('New Applicant');
    $older = ($this->apply)('Earlier Applicant', ['created_at' => now()->subDays(6)]);
    $this->get(route('dashboard'))->assertOk()->assertSeeInOrder(['Earlier Applicant', 'New Applicant'])
        ->assertSee('1 overdue')->assertDontSee('Private background');
    $this->patch(route('employer.applicants.review', $older), ['inbox' => true])->assertSessionHasNoErrors();
    $this->get($this->center)->assertOk()->assertSeeInOrder(['Earlier Applicant', 'Respond to applicant', 'New Applicant', 'Review application'])
        ->assertSee('1 overdue')->assertSee(route('employer.applicants.index', ['application' => $older->id]));
    $this->getJson($this->live.'?screen=actions&kind=review')->assertOk()->assertSee('New Applicant')->assertDontSee('Earlier Applicant');
    $this->post(route('employer.applicants.update', $older), ['template' => 'phone', 'status' => 'Reviewed'])->assertSessionHasNoErrors();
    $this->get($this->center)->assertDontSee('Earlier Applicant');
    $this->actingAs($older->candidate)->patch(route('candidate.submissions.reply', $older), ['reply' => 'interested'])->assertSessionHasNoErrors();
    $this->actingAs($this->owner)->get($this->center.'?kind=schedule')->assertSee('Schedule interview')
        ->assertSee(route('interviews.application.create', $older))->assertDontSee('New Applicant');
    $fresh->forceFill(['withdrawn_at' => now()])->save();
    $this->getJson($this->live.'?screen=action-preview')->assertOk()->assertSee('Earlier Applicant')->assertDontSee('New Applicant');
});

test('only the latest interview drives scheduling, attendance and hiring decisions', function () {
    $entry = ($this->apply)('Interview Case', ['reviewed_at' => now(), 'invitation' => 'video', 'invited_at' => now(), 'interview_reply' => 'interested', 'replied_at' => now()]);
    $meeting = Interview::forceCreate([
        'application_submission_id' => $entry->id, 'job_listing_id' => $this->job->id, 'timezone' => 'America/Denver',
        'duration' => 30, 'format' => 'video', 'location' => 'Secret meeting link', 'slots' => [], 'active_until' => now()->addDay(),
    ]);
    $this->get($this->center)->assertOk()->assertDontSee('Interview Case');
    $meeting->forceFill(['status' => 'requested'])->save();
    $this->get($this->center)->assertSee('Respond to time request')->assertSee(route('interviews.show', $meeting));
    $meeting->forceFill(['active_until' => now()->subHours(50)])->save();
    $this->get($this->center)->assertSee('Offer new times')->assertSee('1 overdue');
    $meeting->forceFill(['starts_at' => now()->subHours(51), 'status' => 'confirmed'])->save();
    $this->get($this->center)->assertSee('Record attendance');
    $meeting->forceFill(['attendance' => 'completed'])->save();
    $this->get($this->center)->assertSee('Decide next steps')->assertDontSee('Secret meeting link');
    $next = $meeting->replicate();
    $next->forceFill(['round_number' => 2, 'attendance' => null, 'starts_at' => now()->addHour(), 'active_until' => now()->addHours(2)])->save();
    $this->get($this->center)->assertDontSee('Interview Case');
});

test('pending offers wait for the candidate and accepted offers prompt completion until hired', function () {
    $entry = ($this->apply)('Offer Case', ['reviewed_at' => now(), 'invited_at' => now(), 'invitation' => 'phone']);
    $offer = JobOffer::forceCreate([
        'owner_id' => $this->owner->id, 'candidate_id' => $entry->user_id, 'job_listing_id' => $this->job->id,
        'employer_id' => $this->company->id, 'application_submission_id' => $entry->id, 'expires_at' => now()->addDays(7),
        'terms' => ['salary' => 'Private offer terms'],
    ]);
    $this->get($this->center)->assertDontSee('Offer Case');
    $offer->forceFill(['status' => 'accepted', 'resolved_at' => now()])->save();
    $this->get($this->center)->assertSee('Complete hiring')->assertSee(route('offers.show', $offer))->assertDontSee('Private offer terms');
    $offer->forceFill(['hired_at' => now()])->save();
    $this->get($this->center)->assertDontSee('Offer Case');
});

test('recruiters only see assigned follow-ups and consented reviews while owner decisions stay private', function () {
    $entry = ($this->apply)('Private Name');
    $other = User::factory()->create()->assignRole('employer');
    $this->company->hiringMembers()->forceCreate(['owner_id' => $this->owner->id, 'user_id' => $other->id,
        'role' => 'recruiter', 'accepted_at' => now(), 'expires_at' => now()->addDay()]);
    $card = PipelineEntry::forceCreate(['application_submission_id' => $entry->id, 'user_id' => $this->owner->id,
        'employer_id' => $this->company->id, 'job_listing_id' => $this->job->id, 'stage' => 'contacted', 'follow_up_on' => '2027-01-07']);
    $this->actingAs($other)->get($this->center)->assertDontSee('Private Name')->assertSee('0 open');
    $card->forceFill(['assigned_to' => $other->id])->save();
    $this->get($this->center)->assertSee('Follow up with candidate')->assertSee('1 overdue')->assertDontSee('Private Name')
        ->assertSee(route('employer.pipeline.index', ['entry' => $card->id]));
    $entry->forceFill(['share_with_recruiter' => true])->save();
    $this->get($this->center)->assertSee('Review application')->assertSee('Private Name');
    $entry->forceFill(['reviewed_at' => now()])->save();
    $this->get($this->center)->assertDontSee('Respond to applicant');
    $this->actingAs($this->owner)->get($this->center)->assertSee('Respond to applicant');
    $entry->forceFill(['withdrawn_at' => now()])->save();
    $this->get($this->center)->assertSee('0 open');
    $this->actingAs($other)->get($this->center)->assertSee('0 open');
});

test('tasks respect company access, closed applications and candidate accounts including live refresh', function () {
    ($this->apply)('Rejected Person', ['rejected_at' => now()]);
    ($this->apply)('Hired Person', ['hired_at' => now()]);
    ($this->apply)('Declined Person', ['invited_at' => now(), 'interview_reply' => 'declined', 'replied_at' => now()]);
    $entry = ($this->apply)('Open Person');
    $this->get($this->center)->assertSee('1 open')->assertSee('Open Person');
    $other = User::factory()->create()->assignRole('employer');
    $this->actingAs($other)->get($this->center)->assertSee('0 open')->assertDontSee('Open Person');
    $this->company->forceFill(['user_id' => $other->id])->save();
    $this->get($this->center)->assertSee('0 open');
    $this->actingAs($this->owner)->get($this->center)->assertSee('0 open');
    $candidate = $entry->candidate;
    $this->actingAs($candidate)->get($this->center)->assertForbidden();
    $this->patch($this->settings, EmployerActions::DEFAULTS)->assertForbidden();
    $this->getJson(route('live.state', PortalChanged::channel($candidate)).'?screen=actions')->assertForbidden();
});

test('the dashboard stays compact and page links keep the selected task filter on live refresh', function () {
    foreach (range(1, 13) as $index) {
        ($this->apply)(sprintf('Person %02d', $index));
    }
    ($this->apply)('Response task', ['reviewed_at' => now()]);
    $this->get(route('dashboard'))->assertSee('14 open')->assertSee('Person 03')->assertDontSee('Person 04');
    $this->get($this->center.'?kind=review')->assertSee('Person 12')->assertDontSee('Person 13')
        ->assertSee($this->center.'?kind=review&page=2');
    $this->getJson($this->live.'?screen=actions&kind=review&page=2')->assertOk()
        ->assertSee('Person 13')->assertDontSee('Person 01')->assertDontSee('Response task');
    $this->getJson($this->center.'?kind=unknown')->assertJsonValidationErrors('kind');
});

test('pipeline follow-ups use Eastern calendar dates and disappear on completion', function () {
    $entry = ($this->apply)('Morning Candidate');
    $card = PipelineEntry::forceCreate(['application_submission_id' => $entry->id, 'user_id' => $this->owner->id,
        'employer_id' => $this->company->id, 'job_listing_id' => $this->job->id, 'stage' => 'shortlisted', 'follow_up_on' => '2027-01-09']);
    $url = $this->center.'?kind=follow';
    $this->travelTo(CarbonImmutable::parse('2027-01-09 04:59:59', 'UTC'));
    $this->get($url)->assertDontSee('Morning Candidate');
    $this->travel(1)->second();
    $this->get($url)->assertSee('Morning Candidate')->assertSee('Due today');
    $this->patch($this->settings, ['review' => 4] + EmployerActions::DEFAULTS)->assertSessionHasNoErrors();
    expect($card->refresh()->follow_up_on->toDateString())->toBe('2027-01-09');
    $this->travel(1)->day();
    $this->get($url)->assertSee('Overdue Jan 9');
    $card->forceFill(['follow_up_on' => null])->save();
    $this->get($url)->assertDontSee('Morning Candidate');
});

test('personal deadlines apply to open work and stay private to the viewer', function () {
    $entry = ($this->apply)('Waiting', ['created_at' => now()->subDays(3)]);
    $this->get($this->center)->assertSee('1 overdue');
    $this->patchJson($this->settings, ['review' => 31, 'schedule' => 0, 'response' => 1])->assertJsonValidationErrors(['review', 'response', 'decision', 'schedule']);
    $data = ['review' => 4] + EmployerActions::DEFAULTS;
    $this->from($this->center)->patch($this->settings, $data)->assertRedirect($this->center)->assertSessionHas('notice');
    expect($this->owner->refresh()->recruiting_deadlines)->toEqual($data)
        ->and($entry->candidate->recruiting_deadlines)->toBeNull();
    $this->get($this->center)->assertSee('1 open')->assertDontSee('1 overdue');
});
