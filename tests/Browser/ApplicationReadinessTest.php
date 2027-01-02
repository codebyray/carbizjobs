<?php

use App\Enums\LinkType;
use App\Models\Employer;
use App\Models\JobListing;
use App\Models\User;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->user = User::factory()->create()->assignRole('candidate');
    $this->actingAs($this->user);
    $this->job = JobListing::factory()->published()->remote()->for(Employer::factory()->active()->for(
        User::factory()->create()->assignRole('employer')
    ))->create([
        'link_type' => LinkType::OnSite, 'required_specialties' => ['Diesel diagnostics'],
        'application_questions' => [
            ['type' => 'number', 'prompt' => 'Years in service?', 'required' => true],
            ['type' => 'number', 'prompt' => 'Hours per week?', 'required' => false],
        ],
    ]);
});

test('mobile readiness checks update before consent and report the submitted materials', function () {
    visit('/submitted-applications/apply/'.$this->job->id)->on()->mobile()
        ->assertSeeIn('.application-checks', 'Missing details')->click('.application-checks button')
        ->assertScript('document.activeElement.name === "experience"')
        ->fill('experience', 'Shop apprentice')->click('.application-checks button')
        ->assertScript('document.activeElement.id === "answer-0"')
        ->fill('#answer-0', '0')->assertSeeIn('.application-checks', 'Ready for review')
        ->fill('#answer-1', '1.001')->assertSee('Correct or clear')->fill('#answer-1', '')->assertSee('Ready for review')
        ->assertSee('0 of 1 answered')->select('#qualification-0', 'no')->assertSee('1 of 1 answered')
        ->fill('cover_letter', 'My introduction')->assertSeeIn('.application-checks li:last-child', 'Included')
        ->press('Review application')->assertSee('Required details complete')->check('input[name=consent]')
        ->press('Edit')->fill('cover_letter', '')->assertSeeIn('.application-checks', 'Not included')
        ->press('Review application')->assertScript('!document.querySelector("[name=consent]").checked')
        ->check('input[name=consent]')->press('Submit application')->assertSeeIn('.portal-toast', 'Application submitted.')
        ->assertNoJavaScriptErrors();
    visit('/applications/readiness')->on()->mobile()->assertSee('Experience summary only')
        ->assertSee('Diesel diagnostics')->assertSee('Without a letter')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertScript('getComputedStyle(document.querySelector(".materials-results tr:last-child td")).gridColumnStart === "1"')
        ->click('.analytics-period a:first-child')->assertSee('Quick Apply performance')
        ->click('.materials-results tbody tr:first-child a')->assertSee('Shop apprentice')->assertNoJavaScriptErrors();

});

test('a newer draft prompts review only while the affected PDF is selected', function () {
    $draft = $this->user->resumeDrafts()->forceCreate(['label' => 'Current draft', 'revision' => (string) Str::uuid(), 'content' => []]);
    $this->user->resumes()->forceCreate([
        'path' => 'private/file1', 'label' => 'Technician', 'filename' => 'tech.pdf', 'size' => 12,
        'format' => 'pdf', 'uploaded_at' => now(), 'is_default' => true, 'resume_draft_id' => $draft->id,
        'draft_revision' => (string) Str::uuid(),
    ]);
    visit('/submitted-applications/apply/'.$this->job->id)->assertSee('Your draft has changed')
        ->fill('#answer-0', '0')->assertSee('Ready for review')
        ->click('Use my experience summary only')->assertDontSee('Your draft has changed')->assertSee('Missing details')
        ->click('input[type=radio][name=resume]:first-of-type:not([value=""])')
        ->assertSee('Your draft has changed')->assertSee('Ready for review')->assertNoJavaScriptErrors();
});
