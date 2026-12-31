<?php

use App\Enums\LinkType;
use App\Models\CandidateProfile;
use App\Models\CandidateSearch;
use App\Models\CertificationReview;
use App\Models\Employer;
use App\Models\JobListing;
use App\Models\User;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    $this->freezeSecond();
    Notification::fake();
    $this->candidate = User::factory()->create()->assignRole('candidate');
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->company = Employer::factory()->active()->for($this->owner)->create();
    $this->profile = CandidateProfile::forceCreate([
        'user_id' => $this->candidate->id, 'display_name' => 'Alex Technician', 'handle' => 'alex-tech',
        'visibility' => 'public', 'discoverable' => true, 'credentials' => 'ASE A5, L1',
    ]);
    $this->item = $this->candidate->certifications()->forceCreate([
        'kind' => 'ase', 'name' => 'A50', 'shared_label' => 'ASE A50', 'visibility' => 'employers',
        'path' => 'private/proof', 'filename' => 'secret.pdf', 'size' => 256, 'mime' => 'application/pdf',
        'expires_on' => today()->addMonth(),
        'use_for_matching' => false,
    ]);
    $this->decision = $this->item->reviews()->forceCreate([
        'status' => 'approved', 'submitted_revision' => 1, 'reviewed_at' => now(), 'consented_at' => now(),
        'consent_version' => CertificationReview::CONSENT_VERSION, 'evidence_digest' => str_repeat('a', 64),
        'internal_note' => 'Internal text', 'feedback' => 'Private feedback',
    ]);
    $this->toggle = route('candidate.certifications.badge', [$this->item, $this->decision]);
    $this->share = function (bool $visible = true) {
        $this->actingAs($this->candidate)->patch($this->toggle, ['revision' => $this->item->refresh()->revision, 'visible' => (int) $visible])
            ->assertRedirect(route('candidate.certifications.index'))->assertSessionHas('notice');
    };
    $this->edit = function (array $overrides) {
        $this->actingAs($this->candidate)->put(route('candidate.certifications.update', $this->item), $overrides + [
            'revision' => $this->item->refresh()->revision, 'kind' => 'ase', 'name' => 'A50',
            'visibility' => $this->item->visibility, 'expires_on' => $this->item->expires_on->toDateString(),
        ])->assertSessionHasNoErrors();
    };
    $this->directory = route('candidates.index', ['reviewed' => 1]);
    $this->search = fn ($term) => route('employer.search.index', ['reviewed' => 1, 'credentials' => $term]);
});

test('a decision is private until the owner explicitly shares it with the chosen audience', function () {
    $url = $this->profile->url();
    $this->actingAs($this->owner)->get($url)->assertOk()->assertSee('ASE A50')->assertSee('Self-reported')->assertDontSee('Document reviewed');
    $this->patch($this->toggle, ['revision' => 1, 'visible' => 1])->assertForbidden();
    $this->actingAs(User::factory()->create()->assignRole('candidate'))->patch($this->toggle, ['revision' => 1, 'visible' => 1])->assertNotFound();
    ($this->share)();
    $this->patch($this->toggle, ['revision' => 1, 'visible' => 0])->assertSessionHasErrors('revision');
    $this->get(route('candidate.profile.preview'))->assertSee('Document reviewed')->assertSee('Approved employers only');
    auth()->logout();
    $this->get($url)->assertDontSee('ASE A50')->assertDontSee('Document reviewed');
    $this->actingAs(User::factory()->create()->assignRole('employer'))->get($url)->assertDontSee('ASE A50');
    $this->actingAs($this->owner)->get($url)->assertSee('Document reviewed')->assertDontSee('Issuer verified')
        ->assertDontSee('Internal text')->assertDontSee('Private feedback')->assertDontSee('secret.pdf')
        ->assertDontSee('private/proof')->assertDontSee($this->item->expires_on->toDateString());
    ($this->edit)(['visibility' => 'profile']);
    expect($this->decision->refresh()->badge_visible)->toBeFalse();
    ($this->share)();
    auth()->logout();
    $this->get($url)->assertSee('Document reviewed');
    $this->get($this->directory)->assertSee('ASE A50')->assertDontSee('Has a reviewed ASE document');
    ($this->edit)(['visibility' => 'private']);
    $this->patch($this->toggle, ['revision' => $this->item->refresh()->revision, 'visible' => 1])->assertSessionHasErrors('badge');
    expect($this->decision->refresh()->badge_visible)->toBeFalse();
});

test('review filters use exact shared codes and saved searches and shortlists follow live eligibility', function () {
    $this->owner->savedCandidates()->create(['candidate_profile_id' => $this->profile->id]);
    $shortlist = route('employer.shortlists.index');
    $this->actingAs($this->owner)->get($this->directory)->assertDontSee('Alex Technician');
    $this->get(($this->search)(''))->assertDontSee('Alex Technician');
    ($this->share)();
    $this->actingAs($this->owner)->get($this->directory)->assertSee('Alex Technician')->assertSee('ASE A50');
    $this->get($shortlist)->assertOk()->assertSee('Document reviewed')->assertSee('ASE A50');
    $this->get(($this->search)(''))->assertSee('Alex Technician');
    $this->get(($this->search)('A5'))->assertDontSee('Alex Technician');
    $this->get(($this->search)('A50, L1'))->assertDontSee('Alex Technician');
    $this->get(($this->search)('ase a50'))->assertSee('Alex Technician')->assertSee('Document reviewed')->assertDontSee('Self-reported certifications');
    $this->post(route('employer.search.store'), ['company' => $this->company->id, 'name' => 'Checked', 'reviewed' => 1, 'credentials' => 'A50'])->assertSessionHasNoErrors();
    $saved = route('employer.search.index', CandidateSearch::sole()->filters);
    $this->get($saved)->assertSee('Alex Technician');
    ($this->share)(false);
    $this->actingAs($this->owner)->get($saved)->assertDontSee('Alex Technician');
    $this->get($shortlist)->assertDontSee('ASE A50');
    ($this->share)();
    $this->profile->forceFill(['discoverable' => false])->save();
    $this->actingAs($this->owner)->get($saved)->assertDontSee('Alex Technician');
    $this->get($shortlist)->assertSee('ASE A50');
    $this->profile->forceFill(['visibility' => 'private'])->save();
    $this->get($shortlist)->assertDontSee('ASE A50');
});

test('expired and changed credentials lose badges even on previously shared profiles', function () {
    ($this->share)();
    $this->travelTo($this->item->expires_on->endOfDay());
    $this->actingAs($this->owner)->get($this->profile->url())->assertSee('Document reviewed');
    $this->travel(1)->day();
    $this->get($this->profile->url())->assertDontSee('ASE A50');
    $this->get(($this->search)('A50'))->assertDontSee('Alex Technician');
    ($this->edit)(['expires_on' => today()->addYear()->toDateString()]);
    expect($this->decision->refresh()->badge_visible)->toBeFalse()->and($this->decision->superseded_at)->not->toBeNull();
    $this->patch($this->toggle, ['revision' => $this->item->refresh()->revision, 'visible' => 1])->assertNotFound();
    $this->actingAs($this->owner)->get($this->profile->url())->assertSee('ASE A50')->assertDontSee('Document reviewed');
});

test('an older approval never supplies a badge for a later request', function () {
    ($this->share)();
    $this->item->reviews()->forceCreate([
        'status' => 'pending', 'submitted_revision' => 2, 'consented_at' => now(),
        'consent_version' => CertificationReview::CONSENT_VERSION, 'evidence_digest' => str_repeat('b', 64),
    ]);
    $this->patch($this->toggle, ['revision' => 2, 'visible' => 1])->assertNotFound();
    $this->actingAs($this->owner)->get($this->profile->url())->assertOk()->assertDontSee('Document reviewed');
    $this->get(($this->search)('A50'))->assertOk()->assertDontSee('Alex Technician');
});

test('only a completed current approval can be shared', function ($status) {
    $this->decision->forceFill(['status' => $status, 'reviewed_at' => isset(CertificationReview::DECISIONS[$status]) ? now() : null])->save();
    $this->actingAs($this->candidate)->patch($this->toggle, ['revision' => 1, 'visible' => 1])->assertNotFound();
    $this->get(route('candidate.certifications.index'))->assertOk()->assertDontSee('Show badge');
})->with(['pending', 'declined', 'needs_info', 'withdrawn']);

test('Quick Apply displays live badges without adding them to private snapshots or granting a recruiter profile access', function () {
    $job = JobListing::factory()->published()->remote()->for($this->company)->create(['link_type' => LinkType::OnSite]);
    $this->actingAs($this->candidate)->post(route('candidate.submissions.store', $job), [
        'version' => $job->applicationVersion($this->candidate), 'experience' => 'Diesel experience',
        'published_at' => $job->published_at->timestamp, 'consent' => 1, 'share_with_recruiter' => 1,
    ])->assertSessionHasNoErrors();
    $entry = $this->candidate->submissions()->sole();
    $inbox = route('employer.applicants.index');
    $listing = route('employer.listings.show', $job);
    $this->actingAs($this->owner)->get($inbox)->assertDontSee('ASE A50');
    ($this->share)();
    $this->actingAs($this->owner)->get($inbox)->assertOk()->assertSee('ASE A50')->assertSee('Document reviewed');
    $this->get($listing)->assertOk()->assertSee('ASE A50');
    expect($entry->refresh()->applicant)->not->toHaveKey('certifications');
    $recruiter = User::factory()->create()->assignRole('employer');
    $this->company->hiringMembers()->forceCreate(['owner_id' => $this->owner->id, 'user_id' => $recruiter->id,
        'role' => 'recruiter', 'accepted_at' => now(), 'expires_at' => now()->addDay()]);
    $this->post(route('employer.applicants.pipeline', $entry), ['stage' => 'interested', 'assigned_to' => $recruiter->id, 'revision' => 0])->assertSessionHasNoErrors();
    $this->actingAs($recruiter)->get($inbox)->assertSee('Diesel experience')->assertDontSee('ASE A50');
    $this->profile->forceFill(['visibility' => 'private'])->save();
    $this->actingAs($this->owner)->get($inbox)->assertDontSee('ASE A50');
    $this->profile->forceFill(['visibility' => 'employers'])->save();
    ($this->share)(false);
    $this->actingAs($this->owner)->get($listing)->assertDontSee('ASE A50');
});
