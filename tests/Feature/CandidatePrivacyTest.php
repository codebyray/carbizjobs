<?php

use App\Enums\LinkType;
use App\Models\ApplicationSubmission;
use App\Models\CandidateCertification;
use App\Models\CandidateProfile;
use App\Models\ContactRequest;
use App\Models\Employer;
use App\Models\JobListing;
use App\Models\PortfolioProject;
use App\Models\ProfessionalReference;
use App\Models\ProfessionalReferenceShare;
use App\Models\ProfileReport;
use App\Models\SkillEndorsement;
use App\Models\User;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    $this->candidate = User::factory()->create()->assignRole('candidate');
    $this->profile = CandidateProfile::forceCreate(['user_id' => $this->candidate->id, 'handle' => 'casey-park', 'display_name' => 'Casey Park',
        'visibility' => 'public', 'headline' => 'Technician', 'intro' => 'Engine repair', 'skills' => 'Brakes'])->refresh();
    $this->project = PortfolioProject::forceCreate(['user_id' => $this->candidate->id, 'visibility' => 'profile', 'title' => 'Engine restoration',
        'details' => ['description' => 'Rebuilt a V8', 'skills' => [], 'tools' => [], 'completed' => null, 'result' => null]]);
    $this->center = route('candidate.privacy.index');
    $this->revoke = route('candidate.privacy.revoke');
    $this->visitor = route('candidate.profile.preview', ['audience' => 'visitor']);
    $this->employer = route('candidate.profile.preview', ['audience' => 'employer']);
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->company = Employer::factory()->active()->for($this->owner)->create();
    $this->submission = function () {
        $job = JobListing::factory()->published()->remote()->for($this->company)->create(['link_type' => LinkType::OnSite]);
        $entry = ApplicationSubmission::forceCreate([
            'job_listing_id' => $job->id, 'owner_id' => $this->owner->id, 'user_id' => $this->candidate->id,
            'job_title' => $job->title, 'company_name' => $this->company->name,
            'applicant' => ['name' => 'Casey', 'email' => $this->candidate->email, 'experience' => 'Service', 'responses' => []],
        ]);
        $entry->portfolioProjects()->attach($this->project);

        return $entry;
    };
    $this->actingAs($this->candidate);
});

test('the center belongs to candidates including those without a profile', function () {
    $this->actingAs($this->owner)->get($this->center)->assertForbidden();
    $this->actingAs(User::factory()->create()->assignRole('candidate'))->get($this->center)
        ->assertOk()->assertSee('No profile shared')->assertDontSee('Engine restoration');
    $this->delete($this->revoke, ['items' => ['project:'.$this->project->id.':1']])->assertNotFound();
    expect($this->project->fresh()->visibility)->toBe('profile');
});

test('audience previews restrict projects and never fall back to the owner draft', function () {
    foreach (['private' => 'Secret draft', 'employers' => 'Workshop tour'] as $audience => $title) {
        $this->project->replicate()->forceFill(['visibility' => $audience, 'title' => $title])->save();
    }
    $this->get($this->visitor)->assertOk()->assertSee('Engine restoration')->assertDontSee('Workshop tour')->assertDontSee('Secret draft');
    $this->get($this->employer)->assertOk()->assertSee('Workshop tour')->assertDontSee('Secret draft');
    $this->profile->forceFill(['visibility' => 'employers'])->save();
    $this->get($this->visitor)->assertOk()->assertSee('hidden from public visitors')->assertDontSee('Engine restoration')->assertDontSee('Casey Park');
    $this->get($this->employer)->assertSee('Workshop tour');
    $this->get(route('candidate.profile.preview', ['audience' => 'unknown']))->assertNotFound();
});

test('unlinking a single project leaves other submissions and profile sharing untouched', function () {
    $entry = ($this->submission)();
    $other = ($this->submission)();
    $key = 'application:'.$entry->id.':'.$this->project->id;
    $this->get($this->center)->assertOk()->assertSee($key)->assertSee($entry->job_title);
    $this->delete($this->revoke, ['items' => [$key]])->assertRedirect($this->center)->assertSessionHasNoErrors();
    expect($entry->portfolioProjects()->count())->toBe(0)->and($other->portfolioProjects()->count())->toBe(1)
        ->and($entry->fresh()->withdrawn_at)->toBeNull()->and($this->project->fresh()->visibility)->toBe('profile');
    $this->delete($this->revoke, ['items' => [$key]])->assertSessionHasErrors('items');
});

test('a single confirmation can hide multiple kinds of credentials and revoke a specific reference', function () {
    $entry = ($this->submission)();
    $contact = ContactRequest::forceCreate(['candidate_profile_id' => $this->profile->id, 'employer_id' => $this->company->id,
        'sender_id' => $this->owner->id, 'status' => 'accepted', 'introduction' => 'We are hiring for a new role.']);
    $ref = ProfessionalReference::forceCreate(['candidate_profile_id' => $this->profile->id,
        'requested_for' => 'Casey Park', 'email' => 'manager@example.com', 'email_key' => str_repeat('a', 64),
        'invited_at' => now(), 'expires_at' => now()->addWeek(), 'status' => 'received', 'consented_at' => now(),
        'statement' => ['name' => 'Alex Supervisor', 'body' => 'Confidential remarks']]);
    $grant = ProfessionalReferenceShare::forceCreate(['professional_reference_id' => $ref->id,
        'contact_request_id' => $contact->id, 'expires_at' => now()->addWeek()]);
    $skill = SkillEndorsement::forceCreate(['contact_request_id' => $contact->id, 'skill_key' => array_key_first(SkillEndorsement::skills($this->profile)),
        'status' => 'endorsed', 'visibility' => 'employers', 'basis' => 'training', 'responded_at' => now()]);
    $this->post(route('candidate.certifications.index'), ['kind' => 'ase', 'name' => 'ASE A5', 'visibility' => 'employers',
        'issued_on' => today()->subYear()->toDateString(), 'expires_on' => today()->addDays(30)->toDateString()])->assertSessionHasNoErrors();
    $cert = CandidateCertification::sole();
    $keys = ['project:'.$this->project->id.':1', 'reference:'.$grant->id, 'endorsement:'.$skill->id.':employers', 'certificate:'.$cert->id.':1'];
    $this->get($this->center)->assertOk()->assertSee($keys)->assertSee('Alex Supervisor')
        ->assertDontSee('manager@example.com')->assertDontSee('Confidential remarks');
    $this->get($this->visitor)->assertDontSee($cert->shared_label)->assertDontSee($this->company->name);
    $this->get($this->employer)->assertSee($cert->shared_label)->assertSee($this->company->name)->assertDontSee('Alex Supervisor');
    $this->delete($this->revoke, ['items' => $keys])->assertRedirect($this->center)->assertSessionHasNoErrors();
    expect($entry->portfolioProjects()->count())->toBe(0)->and($this->project->fresh()->visibility)->toBe('private')
        ->and($cert->fresh()->shared_label)->toBeNull()->and($skill->fresh()->visibility)->toBe('private')
        ->and($grant->fresh())->toBeNull()->and($ref->fresh()->status)->toBe('received');
});

test('a stale or foreign selection rolls back every change', function () {
    $entry = ($this->submission)();
    $key = 'application:'.$entry->id.':'.$this->project->id;
    $this->delete($this->revoke, ['items' => [$key, 'project:'.$this->project->id.':2']])->assertSessionHasErrors('items');
    $this->delete($this->revoke, ['items' => [$key, 'reference:12345']])->assertNotFound();
    $this->delete($this->revoke, ['items' => [$key, $key]])->assertSessionHasErrors('items.0');
    expect($entry->portfolioProjects()->count())->toBe(1);
});

test('going private through the center clears links and hides both audiences', function () {
    $entry = ($this->submission)();
    $this->patch(route('candidate.privacy.visibility'), ['revision' => $this->profile->revision,
        'visibility' => 'private', 'discoverable' => 1, 'indexable' => 1, 'accepts_contact' => 1])
        ->assertRedirect($this->center)->assertSessionHasNoErrors();
    expect($entry->portfolioProjects()->count())->toBe(0)->and($this->profile->refresh()->discoverable)->toBeFalse()
        ->and($this->profile->indexable)->toBeFalse()->and($this->profile->accepts_contact)->toBeFalse();
    $this->get($this->employer)->assertSee('hidden from approved employers')->assertDontSee('Casey Park');
    $this->get($this->visitor)->assertSee('hidden from public visitors')->assertDontSee('Engine restoration');
});

test('held projects and profiles never appear in either audience preview', function () {
    $hold = ['candidate_profile_id' => $this->profile->id, 'revision' => 1, 'label' => 'Reported content',
        'reason' => 'privacy', 'requested_at' => now(), 'hidden_at' => now()];
    ProfileReport::forceCreate($hold + ['report_key' => str_repeat('a', 64), 'part' => 'project', 'portfolio_project_id' => $this->project->id]);
    foreach ([$this->visitor, $this->employer] as $url) {
        $this->get($url)->assertOk()->assertSee('Casey Park')->assertDontSee('Engine restoration');
    }
    ProfileReport::forceCreate($hold + ['report_key' => str_repeat('b', 64), 'part' => 'profile']);
    $this->get($this->center)->assertOk()->assertSee('On hold')->assertSee('Paused');
    foreach ([$this->visitor, $this->employer] as $url) {
        $this->get($url)->assertOk()->assertSee('Your profile is hidden')->assertDontSee('Casey Park');
    }
});

test('read only access cannot revoke settings or application links', function () {
    $entry = ($this->submission)();
    $this->candidate->roles()->firstOrFail()->revokePermissionTo(['profile.own.update', 'applications.own.withdraw']);
    $this->actingAs($this->candidate->fresh());
    $this->get($this->center)->assertOk()->assertSee('read-only access')->assertDontSee('name="items[]"', false);
    $this->patch(route('candidate.privacy.visibility'), ['revision' => 1, 'visibility' => 'private'])->assertForbidden();
    $this->delete($this->revoke, ['items' => ['project:'.$this->project->id.':1']])->assertForbidden();
    $this->delete($this->revoke, ['items' => ['application:'.$entry->id.':'.$this->project->id]])->assertForbidden();
    expect($entry->portfolioProjects()->count())->toBe(1);
});
