<?php

use App\Enums\LinkType;
use App\Models\CandidateProfile;
use App\Models\Employer;
use App\Models\ExternalJob;
use App\Models\InterviewAnswer;
use App\Models\JobListing;
use App\Models\JobSource;
use App\Models\User;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->company = Employer::factory()->active()->for($this->owner)->create();
    $this->candidate = User::factory()->create()->assignRole('candidate');
    $this->job = JobListing::factory()->published()->remote()->for($this->company)->create([
        'title' => 'Shop technician', 'link_type' => LinkType::OnSite, 'experience_years' => 2,
        'ase_certifications' => ['ASE A5', 'A50'], 'specialties' => ['Electrical diagnostics'],
        'required_skills' => ['Welding', 'EV'], 'preferred_equipment' => ['Alignment bench'],
    ]);
    $this->draft = $this->candidate->resumeDrafts()->forceCreate([
        'label' => 'Welding', 'revision' => (string) Str::uuid(),
        'content' => ['template' => 'modern', 'name' => 'EV', 'summary' => 'Electrical diagnostics and service',
            'skills' => 'Welding', 'hidden' => ['skills'], 'certifications' => 'ASE A50',
            'experience' => [['title' => 'Mechanic', 'description' => 'Used an alignment BENCH']],
            'education' => [], 'accomplishments' => []],
    ]);
    $this->actingAs($this->candidate);
    $this->url = route('candidate.resumes.match');
    $this->key = 'direct-'.$this->job->id;
    $this->matchUrl = $this->url.'?job='.$this->key;
    $this->editUrl = route('candidate.resumes.builder', ['version' => $this->draft->id, 'job' => $this->key]);
});

test('a comparison checks printable evidence, keeps context separate and never infers years', function () {
    $response = $this->get($this->matchUrl)->assertOk()->assertSee('Check dates')->assertSee('1 of 4 mentioned')
        ->assertSee('Edit for this job')->assertSee($this->editUrl);
    expect($response->headers->get('Cache-Control'))->toContain('no-store');
    $groups = $response->viewData('report')['groups'];
    expect($groups['required'][0]['manual'])->toBeTrue()
        ->and(array_column($groups['required'], 'found'))->toBe([[], [], ['Certifications'], [], []])
        ->and($groups['preferred'][0]['found'])->toBe(['Work experience'])
        ->and($groups['context'][0]['found'])->toBe(['Professional summary']);
    $this->get($this->job->publicUrl())->assertOk()->assertSee('Match my resume');
    $this->get(route('candidate.submissions.store', $this->job))->assertOk()->assertSee('Match my resume');
});

test('only relevant owner records are suggested and opening the builder never changes a version', function () {
    CandidateProfile::forceCreate(['user_id' => $this->candidate->id, 'handle' => 'alex-park', 'display_name' => 'Alex Park', 'skills' => 'Welding, Painting']);
    $this->job->update(['preferred_ase_certifications' => ['A1', 'A2']]);
    foreach (['A5', 'A50', 'A1', 'A2', 'A3'] as $code) {
        $this->candidate->certifications()->forceCreate(['kind' => 'ase', 'name' => $code, 'visibility' => 'private',
            'path' => 'secret-file', 'use_for_matching' => $code !== 'A1', 'expires_on' => $code === 'A2' ? today()->subDay() : null]);
    }
    $example = ['user_id' => $this->candidate->id, 'kind' => 'accomplishment', 'competency' => 'technical',
        'title' => 'Frame repair', 'details' => ['action' => 'Welding on frames', 'result' => 'Faster repairs', 'reference' => 'Personal note']];
    InterviewAnswer::forceCreate($example);
    InterviewAnswer::forceCreate(['user_id' => $this->owner->id, 'title' => 'Foreign story'] + $example);
    InterviewAnswer::forceCreate(['kind' => 'star', 'title' => 'STAR story'] + $example);
    InterviewAnswer::forceCreate(['title' => 'Other example', 'details' => ['action' => 'Sales']] + $example);
    $response = $this->get($this->matchUrl)->assertOk()->assertSee('Frame repair')->assertDontSee('Faster repairs');
    expect(array_column($response->viewData('report')['ideas'], 'title'))->toBe(['ASE A5', 'Welding', 'Frame repair']);
    $this->get($this->editUrl)->assertOk()->assertSee('Review suggestions')->assertSee('Faster repairs')
        ->assertDontSee('Personal note')->assertDontSee('secret-file')->assertDontSee('Foreign story')->assertDontSee('STAR story');
    expect($this->draft->fresh()->revision)->toBe($this->draft->revision);
});

test('candidate and listing access are rechecked on every route', function () {
    $other = User::factory()->create()->assignRole('candidate');
    $this->actingAs($other)->get($this->matchUrl.'&resume=version-'.$this->draft->id)->assertNotFound();
    $this->get($this->editUrl)->assertNotFound();
    $this->actingAs($this->owner)->get($this->matchUrl)->assertForbidden();
    $this->actingAs($this->candidate)->get($this->url.'?job=bad-key')->assertNotFound();
    $this->job->forceFill(['published_at' => now()->subWeek(), 'expires_at' => now()->subDay()])->save();
    $this->get($this->matchUrl)->assertNotFound();
    $this->post($this->matchUrl.'&resume=text', ['text' => 'Private'])->assertNotFound();
    $this->get($this->editUrl)->assertNotFound();
});

test('a saved PDF uses only its matching revision and pasted text stays out of the session and response', function () {
    $file = $this->candidate->resumes()->forceCreate(['path' => 'private/example.pdf', 'size' => 1024, 'format' => 'pdf',
        'label' => 'My PDF', 'filename' => 'one.pdf', 'uploaded_at' => now(), 'resume_draft_id' => $this->draft->id, 'draft_revision' => $this->draft->revision]);
    $url = $this->matchUrl.'&resume=file-'.$file->id;
    $this->get($url)->assertOk()->assertSee('1 of 4 mentioned');
    $this->draft->forceFill(['revision' => (string) Str::uuid()])->save();
    $this->get($url)->assertOk()->assertSee('Check pasted text')->assertDontSee('1 of 4 mentioned');
    $this->post($url, ['text' => 'Personal material about welding and EV'])->assertOk()->assertSee('2 of 4 mentioned')
        ->assertDontSee('Personal material')->assertSessionMissing('_old_input.text');
    $this->post($url, ['text' => str_repeat('x', 50001)])->assertStatus(422)->assertSessionMissing('_old_input.text');
    $this->get($url)->assertSee('Check pasted text');
    $this->actingAs(User::factory()->create()->assignRole('candidate'))->get($url)->assertNotFound();
});

test('the picker respects saved jobs and confidential names and can check a Word preview against a partner listing', function () {
    $this->job->update(['is_confidential' => true]);
    $this->get($this->url.'?q='.urlencode($this->company->name))->assertOk()->assertDontSee('Shop technician');
    $this->get($this->url.'?saved=1')->assertDontSee('Shop technician');
    $this->job->saves()->create(['user_id' => $this->candidate->id]);
    $this->get($this->url.'?saved=1')->assertOk()->assertSee('Shop technician')->assertDontSee($this->company->name);
    $partner = ExternalJob::factory()->for(JobSource::factory()->create(['is_enabled' => true]), 'source')
        ->create(['title' => 'Fleet mechanic', 'workplace' => 'remote', 'state_code' => null, 'city' => null, 'zip_code' => null, 'description' => 'Electrical diagnostics and ASE A5']);
    $file = $this->candidate->resumes()->forceCreate(['path' => 'private/example.docx', 'size' => 1024, 'format' => 'docx',
        'label' => 'My Word file', 'filename' => 'one.docx', 'uploaded_at' => now(), 'preview_text' => 'ASE A5']);
    $this->get($this->url.'?kind=partner&q=Fleet')->assertOk()->assertSee('Fleet mechanic');
    $this->get($this->url.'?job=partner-'.$partner->id.'&resume=file-'.$file->id)->assertOk()
        ->assertSee('Other terms in this listing')->assertSee('1 of 2 mentioned')->assertDontSee('Required qualifications');
});
