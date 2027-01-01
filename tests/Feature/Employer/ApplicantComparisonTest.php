<?php

use App\Enums\LinkType;
use App\Models\ApplicationSubmission;
use App\Models\CandidateProfile;
use App\Models\CertificationReview;
use App\Models\Employer;
use App\Models\Finalist;
use App\Models\Interview;
use App\Models\JobListing;
use App\Models\PipelineEntry;
use App\Models\User;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->company = Employer::factory()->active()->for($this->owner)->create();
    $this->position = ['title' => 'Service advisor', 'workplace' => 'remote', 'city' => null,
        'state_code' => null, 'zip_code' => null, 'link_type' => LinkType::OnSite];
    $this->job = JobListing::factory()->published()->for($this->company)->create($this->position);
    $this->apply = function (string $name, array $answers = [], ?JobListing $job = null) {
        $job ??= $this->job;
        $candidate = User::factory()->create()->assignRole('candidate');

        return ApplicationSubmission::forceCreate([
            'owner_id' => $this->owner->id, 'user_id' => $candidate->id, 'job_listing_id' => $job->id,
            'applicant' => ['name' => $name, 'email' => $candidate->email, 'experience' => $name.' experience', 'responses' => $answers],
            'company_name' => $this->company->name, 'job_title' => $job->title,
        ]);
    };
    $this->first = ($this->apply)('Alex Applicant', [['question' => 'Which tools?', 'answer' => 'Scan tool'], ['question' => 'When?', 'answer' => 'Monday']]);
    $this->second = ($this->apply)('Blair Baker', [['question' => 'When?', 'answer' => 'Friday'], ['question' => 'Which tools?', 'answer' => 'Multimeter']]);
    $this->url = route('employer.applicants.compare');
    $this->select = fn ($entry) => $this->postJson($this->url, ['add' => 'application-'.$entry->id]);
    $this->actingAs($this->owner);
});

test('owners can compare current finalist recommendations without moving private notes into comparison', function () {
    $this->post(route('employer.finalists.store', ['application', $this->first]))->assertSessionHasNoErrors();
    $item = Finalist::sole();
    $item->reviews()->forceCreate(['round' => 1, 'reviewer_id' => $this->owner->id, 'due_on' => today(),
        'recommendation' => 'discuss', 'feedback' => 'Private consideration', 'submitted_at' => now()]);
    ($this->select)($this->first)->assertOk();
    ($this->select)($this->second)->assertOk();
    $this->get($this->url)->assertOk()->assertSee('Discuss further · 1')->assertSee('Not a finalist')
        ->assertDontSee('Private consideration')->assertSee(route('employer.finalists.show', $item));
    $item->forceFill(['round' => 2])->save();
    $this->get($this->url)->assertSee('Round 2')->assertDontSee('Discuss further · 1');
});

test('comparison aligns snapshots by question and rechecks access after withdrawal', function () {
    $this->get($this->url)->assertOk()->assertSee('Choose at least two');
    ($this->select)($this->first)->assertOk();
    $this->get($this->url)->assertDontSee('Scan tool');
    ($this->select)($this->second)->assertOk();
    $this->get($this->url)->assertOk()->assertSeeInOrder(['Alex Applicant experience', 'Blair Baker experience',
        'Which tools?', 'Scan tool', 'Multimeter', 'When?', 'Monday', 'Friday'])
        ->assertDontSee($this->first->candidate->email)->assertDontSee('Not assessed')
        ->assertHeader('Cache-Control', 'no-store, private');
    expect($this->first->fresh()->reviewed_at)->toBeNull();
    $this->first->forceFill(['withdrawn_at' => now()])->save();
    $this->get($this->url)->assertOk()->assertDontSee('Alex Applicant')->assertDontSee('Scan tool');
    ($this->select)($this->first)->assertNotFound();
});

test('comparison enforces one listing and four distinct people with removable session selections', function () {
    $other = JobListing::factory()->published()->for($this->company)->create($this->position);
    ($this->select)($this->first)->assertOk();
    ($this->select)(($this->apply)('Wrong position', [], $other))->assertUnprocessable();
    ($this->select)($this->first)->assertOk();
    foreach ([$this->second, ($this->apply)('Third person'), ($this->apply)('Fourth person')] as $entry) {
        ($this->select)($entry)->assertOk();
    }
    ($this->select)(($this->apply)('Fifth person'))->assertUnprocessable();
    $this->get($this->url)->assertSee('4 people')->assertSee('Fourth person')->assertDontSee('Wrong position')->assertDontSee('Fifth person');
    $this->postJson($this->url, ['remove' => 'application-'.$this->first->id])->assertOk();
    $this->get($this->url)->assertSee('3 people')->assertSee('Fourth person')->assertDontSee('Scan tool');
    $this->postJson($this->url, ['clear' => 1])->assertOk();
    $this->get($this->url)->assertSee('Choose at least two')->assertDontSee('Blair Baker');
    $this->postJson($this->url, ['add' => 'unknown-1'])->assertUnprocessable();
    $this->actingAs(User::factory()->create()->assignRole('employer'));
    ($this->select)($this->first)->assertNotFound();
    $this->actingAs($this->first->candidate)->get($this->url)->assertForbidden();
    ($this->select)($this->second)->assertForbidden();
});

test('comparison respects profile discovery, hidden work, certification privacy and current badge visibility', function () {
    $profile = CandidateProfile::forceCreate(['user_id' => $this->first->user_id, 'handle' => 'alex-tech',
        'display_name' => 'Alex Tech', 'visibility' => 'employers', 'discoverable' => true, 'skills' => 'Welding, Diagnostics',
        'experience' => [['visible' => false, 'title' => 'Secret role'], ['visible' => true, 'title' => 'Service writer', 'company' => 'Secret dealer']]]);
    $cert = $this->first->candidate->certifications()->forceCreate([
        'kind' => 'ase', 'name' => 'A50', 'shared_label' => 'ASE A50', 'visibility' => 'employers',
        'path' => 'private/proof', 'filename' => 'secret.pdf', 'size' => 256, 'mime' => 'application/pdf', 'expires_on' => today()->addMonth(),
    ]);
    $cert->reviews()->forceCreate([
        'status' => 'approved', 'submitted_revision' => 1, 'reviewed_at' => now(), 'consented_at' => now(),
        'consent_version' => CertificationReview::CONSENT_VERSION, 'evidence_digest' => str_repeat('a', 64), 'badge_visible' => true,
    ]);
    ($this->select)($this->first)->assertOk();
    ($this->select)($this->second)->assertOk();
    $this->get($this->url)->assertOk()->assertSee('Welding')->assertSee('Service writer')->assertDontSee('Secret role')
        ->assertDontSee('Secret dealer')->assertSee('ASE A50 · Document reviewed')->assertDontSee('secret.pdf');
    $cert->forceFill(['expires_on' => today()->subDay()])->save();
    $this->get($this->url)->assertDontSee('ASE A50')->assertSee('Welding');
    $cert->forceFill(['expires_on' => today()->addMonth()])->save();
    $profile->forceFill(['discoverable' => false])->save();
    $this->get($this->url)->assertDontSee('Welding')->assertSee('ASE A50 · Document reviewed');
    $profile->forceFill(['visibility' => 'private'])->save();
    $this->get($this->url)->assertDontSee('ASE A50')->assertDontSee('Service writer')->assertSee('Scan tool');
});

test('comparison includes authorized sourced cards and only the latest team evaluation without private notes', function () {
    $profile = CandidateProfile::forceCreate(['user_id' => $this->first->user_id, 'handle' => 'alex-tech',
        'display_name' => 'Alex Tech', 'visibility' => 'employers', 'skills' => 'Welding']);
    $card = PipelineEntry::forceCreate(['user_id' => $this->owner->id, 'employer_id' => $this->company->id,
        'candidate_profile_id' => $profile->id, 'job_listing_id' => $this->job->id, 'stage' => 'shortlisted']);
    foreach (['First evaluation', 'Final evaluation'] as $note) {
        $card->activities()->forceCreate(['actor_id' => $this->owner->id, 'team_note' => true, 'recommendation' => 'advance', 'note' => $note]);
    }
    $card->activities()->forceCreate(['actor_id' => $this->owner->id, 'note' => 'Confidential note']);
    $this->postJson($this->url, ['add' => 'pipeline-'.$card->id])->assertOk();
    ($this->select)($this->first)->assertUnprocessable();
    ($this->select)($this->second)->assertOk();
    $this->get($this->url)->assertOk()->assertSee('Final evaluation')->assertDontSee('First evaluation')
        ->assertDontSee('Confidential note')->assertSee('Welding')->assertSee('Scan tool');
    $profile->forceFill(['visibility' => 'private'])->save();
    $this->get($this->url)->assertDontSee('Welding')->assertDontSee('Final evaluation')->assertDontSee('Scan tool');
});

test('comparison rechecks assignment and consent separately from interview authorization and excludes drafts', function () {
    $recruiter = User::factory()->create()->assignRole('employer');
    $seat = $this->company->hiringMembers()->forceCreate(['owner_id' => $this->owner->id, 'user_id' => $recruiter->id,
        'role' => 'recruiter', 'accepted_at' => now()->subDays(3), 'expires_at' => now()->addDay()]);
    $this->first->forceFill(['invited_at' => now()->subDays(3), 'invitation' => 'video', 'replied_at' => now()->subDays(2), 'interview_reply' => 'interested'])->save();
    $meeting = Interview::forceCreate([
        'application_submission_id' => $this->first->id, 'job_listing_id' => $this->job->id,
        'interviewer_id' => $seat->id, 'interviewer_approved_at' => now()->subDay(), 'attendance' => 'completed',
        'starts_at' => now()->subHours(2), 'active_until' => now()->subHour(), 'duration' => 60,
        'timezone' => 'America/Denver', 'format' => 'phone', 'location' => 'Private line', 'slots' => [], 'status' => 'confirmed',
    ]);
    $meeting->scorecards()->forceCreate(['revision' => 1, 'reviewer_id' => $this->owner->id, 'submitted_at' => now(),
        'feedback' => ['ratings' => ['skills' => 5], 'strengths' => 'Owner feedback', 'recommendation' => 'hire']]);
    $draft = $meeting->scorecards()->forceCreate(['revision' => 1, 'reviewer_id' => $recruiter->id,
        'feedback' => ['ratings' => ['skills' => 0], 'strengths' => 'Recruiter feedback']]);
    ($this->select)($this->first)->assertOk();
    ($this->select)($this->second)->assertOk();
    $this->get($this->url)->assertOk()->assertSee('Owner feedback')->assertDontSee('Recruiter feedback');
    $draft->forceFill(['submitted_at' => now()])->save();
    $this->get($this->url)->assertSee('Recruiter feedback')->assertSee($recruiter->name)->assertSee('5.0 / 5 (1)')->assertSee('Not assessed');
    $this->actingAs($recruiter)->get($this->url)->assertDontSee('Scan tool');
    foreach ([$this->first, $this->second] as $entry) {
        $card = PipelineEntry::forceCreate(['user_id' => $this->owner->id, 'employer_id' => $this->company->id,
            'application_submission_id' => $entry->id, 'job_listing_id' => $this->job->id,
            'assigned_to' => $recruiter->id, 'stage' => 'shortlisted']);
        ($this->select)($entry)->assertNotFound();
        $this->postJson($this->url, ['add' => 'pipeline-'.$card->id])->assertNotFound();
        $entry->forceFill(['share_with_recruiter' => true])->save();
        ($this->select)($entry)->assertOk();
    }
    $this->get($this->url)->assertSee('Scan tool')->assertSee('Recruiter feedback')->assertDontSee('Owner feedback');
    $meeting->forceFill(['interviewer_approved_at' => null])->save();
    $this->get($this->url)->assertSee('Scan tool')->assertDontSee('Recruiter feedback');
    $card->forceFill(['assigned_to' => null])->save();
    $this->get($this->url)->assertDontSee('Blair Baker')->assertDontSee('Scan tool');
});
