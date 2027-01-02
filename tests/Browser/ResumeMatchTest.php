<?php

use App\Enums\LinkType;
use App\Models\CandidateProfile;
use App\Models\Employer;
use App\Models\JobListing;
use App\Models\User;
use Illuminate\Support\Str;

beforeEach(function () {
    $owner = User::factory()->create()->assignRole('candidate');
    $this->actingAs($owner);
    $this->job = JobListing::factory()->published()->remote()->for(Employer::factory()->active()->for(
        User::factory()->create()->assignRole('employer')
    ))->create(['title' => 'Shop technician', 'link_type' => LinkType::OnSite, 'required_skills' => ['Welding', 'Diagnostics']]);
    $this->draft = $owner->resumeDrafts()->forceCreate([
        'label' => 'Shop resume', 'revision' => (string) Str::uuid(),
        'content' => ['template' => 'modern', 'name' => 'Alex Park', 'summary' => 'Vehicle inspections',
            'skills' => 'Diagnostics', 'experience' => [], 'education' => [], 'accomplishments' => []],
    ]);
    CandidateProfile::forceCreate(['user_id' => $owner->id, 'handle' => 'alex-park', 'display_name' => 'Alex Park', 'skills' => 'Welding, Painting']);
});

test('a candidate reviews a suggested skill, explicitly imports it and rechecks the saved version', function () {
    visit('/resumes')->click('.em-heading a[href$="/resumes/match"]')
        ->assertSee('Choose a job')->click('button[name=job]')->assertSee('1 of 2 mentioned')
        ->assertSee('Not mentioned')->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('Edit for this job')->press('Review suggestions')
        ->assertSeeIn('dialog[open]', 'Welding')->assertDontSeeIn('dialog[open]', 'Painting')
        ->click('dialog[open] input[value="0"]')->press('Import selected')->assertSee('Selection copied.')
        ->click('.builder-toolbar .primary')->assertSee('Draft saved privately.')
        ->click('a[href*="/resumes/match?job="]')->assertSee('2 of 2 mentioned')->assertNoJavaScriptErrors();
    expect($this->draft->fresh()->content['skills'])->toBe('Diagnostics, Welding');
});

test('mobile candidates can switch to a one-time text comparison', function () {
    visit('/resumes/match?job=direct-'.$this->job->id)->on()->mobile()
        ->assertSee('1 of 2 mentioned')->select('select[name=resume]', 'text')->press('Compare resume')
        ->fill('textarea[name=text]', 'Welding and diagnostics')->press('Check pasted text')
        ->assertSee('2 of 2 mentioned')->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertNoJavaScriptErrors();
});

test('Quick Apply matches the selected file and leaves the application open', function () {
    foreach (['Shop', 'Service'] as $index => $label) {
        $files[] = auth()->user()->resumes()->forceCreate([
            'label' => $label, 'filename' => 'resume.pdf', 'format' => 'pdf', 'path' => 'private/'.$label,
            'size' => 400, 'uploaded_at' => now(), 'is_default' => $index === 0 ? true : null,
        ]);
    }
    visit(route('candidate.submissions.store', $this->job, false))
        ->assertAttribute('a[data-base]', 'target', '_blank')
        ->assertScript('document.querySelector("a[data-base]").href.endsWith("resume=file-'.$files[0]->id.'")')
        ->click('input[name="resume"][value="'.$files[1]->selectionKey().'"]')
        ->assertScript('document.querySelector("a[data-base]").href.endsWith("resume=file-'.$files[1]->id.'")')
        ->assertNoJavaScriptErrors();
});
