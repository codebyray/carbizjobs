<?php

use App\Enums\LinkType;
use App\Models\ApplicationSubmission;
use App\Models\CandidateProfile;
use App\Models\CertificationReview;
use App\Models\Employer;
use App\Models\JobListing;
use App\Models\User;
use App\Support\JobQualifications;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->company = Employer::factory()->active()->for($this->owner)->create();
    $this->candidate = User::factory()->create()->assignRole('candidate');
    $this->job = JobListing::factory()->published()->remote()->for($this->company)->create([
        'link_type' => LinkType::OnSite, 'experience_years' => 2,
        'ase_certifications' => ['ASE A5', 'A50'], 'specialties' => ['Shop description'],
        'required_specialties' => ['Diesel'], 'preferred_equipment' => ['Alignment bench'],
    ]);
    $this->apply = route('candidate.submissions.store', $this->job);
    $this->data = ['version' => $this->job->applicationVersion($this->candidate), 'experience' => 'Service advisor',
        'consent' => '1', 'published_at' => $this->job->published_at->timestamp];
    $this->actingAs($this->candidate);
});

test('public details, keyword search and Quick Apply distinguish shop work from job qualifications', function () {
    $this->get($this->job->publicUrl())->assertOk()->assertSee('Required specialties')
        ->assertSee('Preferred equipment experience')->assertSee('Alignment bench')->assertSee('Shop description');
    $this->get(route('jobs.index', ['q' => 'Alignment bench']))->assertOk()->assertSee($this->job->title);
    $this->get($this->apply)->assertOk()->assertSeeInOrder(['Required qualifications', '2+ years of experience',
        'ASE A5', 'Specialty · Diesel', 'Preferred qualifications', 'Equipment experience · Alignment bench'])
        ->assertDontSee('Shop description');
    $this->job->update(['experience_years' => 0, 'ase_certifications' => null, 'required_specialties' => null, 'preferred_equipment' => null]);
    expect(JobQualifications::criteria($this->job))->toBeEmpty();
    $this->get($this->apply)->assertOk()->assertDontSee('Job qualifications');
    $this->post($this->apply, ['version' => $this->job->applicationVersion($this->candidate),
        'qualifications' => [['answer' => 'yes']]] + $this->data)->assertSessionHasErrors('qualifications');
});

test('a qualification response belongs to the exact listing version and cannot invent evidence', function () {
    $this->post($this->apply, $this->data + ['qualifications' => [
        ['answer' => 'verified'], ['note' => str_repeat('a', 301)], ['required' => false], 8 => ['answer' => 'yes'],
    ]])->assertSessionHasErrors(['qualifications', 'qualifications.0.answer', 'qualifications.1.note', 'qualifications.2']);
    $this->job->update(['required_specialties' => null, 'preferred_specialties' => ['Diesel']]);
    $this->post($this->apply, $this->data + ['qualifications' => [3 => ['answer' => 'yes']]])->assertSessionHasErrors('listing');
    expect(ApplicationSubmission::count())->toBe(0);
});

test('unmet and unanswered requirements allow submission and preserve private evidence across listing edits', function () {
    $this->post($this->apply, $this->data + ['qualifications' => [
        0 => ['answer' => 'no'], 3 => ['answer' => 'yes', 'note' => 'Fleet training'],
        4 => ['note' => 'Apprentice course'],
    ]])->assertSessionHasNoErrors();
    $entry = ApplicationSubmission::sole();
    expect($entry->status())->toBe('Submitted')
        ->and($entry->getRawOriginal('applicant'))->not->toContain('Fleet training')
        ->and($entry->applicant['qualifications'])->toHaveCount(5);
    $this->job->update(['preferred_equipment' => ['Lift'], 'required_specialties' => ['Engine repair', 'diesel']]);
    $receipt = route('candidate.submissions.show', $entry);
    $this->get($receipt)->assertOk()->assertSee('Alignment bench')->assertSee('Fleet training')
        ->assertSee('Self-reported · Not yet')->assertDontSee('Engine repair');
    $record = route('employer.applicants.record', $entry);
    $this->actingAs(User::factory()->create()->assignRole('employer'))->get($record)->assertNotFound();
    $this->actingAs($this->owner);
    foreach ([$record, route('employer.applicants.index'), route('employer.listings.show', $this->job)] as $url) {
        $this->get($url)->assertOk()->assertSeeInOrder(['Unknown · No answer', 'Engine repair', 'Unknown · Not asked',
            'Specialty · diesel', 'Self-reported · Yes', 'Fleet training', 'Equipment experience · Lift',
            'Unknown · Not asked', 'Earlier qualifications', 'Alignment bench', 'Apprentice course']);
    }
    expect($entry->fresh()->reviewed_at)->toBeNull();
});

test('comparison aligns current requirements with live exact badges and shared profile evidence only', function () {
    $profile = CandidateProfile::forceCreate(['user_id' => $this->candidate->id, 'handle' => 'alex-tech',
        'display_name' => 'Alex Tech', 'visibility' => 'employers', 'discoverable' => true, 'specialties' => 'Diesel']);
    $cert = $this->candidate->certifications()->forceCreate([
        'kind' => 'ase', 'name' => 'A50', 'shared_label' => 'ASE A50', 'visibility' => 'employers',
        'path' => 'private/proof', 'filename' => 'secret.pdf', 'size' => 256, 'mime' => 'application/pdf', 'expires_on' => today()->addMonth(),
    ]);
    $review = $cert->reviews()->forceCreate([
        'status' => 'approved', 'submitted_revision' => 1, 'reviewed_at' => now(), 'consented_at' => now(),
        'consent_version' => CertificationReview::CONSENT_VERSION, 'evidence_digest' => str_repeat('a', 64), 'badge_visible' => true,
    ]);
    $this->post($this->apply, $this->data + ['qualifications' => [4 => ['note' => 'Bench operator']]])->assertSessionHasNoErrors();
    $first = ApplicationSubmission::sole();
    $other = User::factory()->create()->assignRole('candidate');
    $this->actingAs($other)->post($this->apply, ['version' => $this->job->applicationVersion($other)] + $this->data)->assertSessionHasNoErrors();
    $url = route('employer.applicants.compare');
    $this->actingAs($this->owner);
    foreach (ApplicationSubmission::orderBy('id')->get() as $entry) {
        $this->postJson($url, ['add' => 'application-'.$entry->id])->assertOk();
    }
    $marker = 'Document reviewed · Shared ASE badge';
    $record = route('employer.applicants.record', $first);
    $this->get($record)->assertOk()->assertSee($marker)->assertDontSee('secret.pdf');
    $response = $this->get($url)->assertOk()->assertSeeInOrder(['Required qualifications', 'ASE A5', 'Unknown · No answer',
        'ASE A50', $marker, 'Unconfirmed · Listed on shared profile', 'Preferred qualifications', 'Bench operator'])
        ->assertDontSee('private/proof')->assertDontSee('secret.pdf');
    expect(substr_count($response->getContent(), $marker))->toBe(1);
    $review->forceFill(['badge_visible' => false])->save();
    $profile->forceFill(['visibility' => 'private'])->save();
    $this->get($record)->assertDontSee($marker);
    $this->get($url)->assertDontSee($marker)->assertDontSee('Unconfirmed · Listed on shared profile')->assertSee('Bench operator');
    $first->forceFill(['withdrawn_at' => now()])->save();
    $this->get($url)->assertDontSee('Bench operator');
    $this->get($record)->assertNotFound();
});
