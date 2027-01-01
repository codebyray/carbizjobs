<?php

use App\Enums\LinkType;
use App\Models\ApplicationSubmission;
use App\Models\Employer;
use App\Models\JobListing;
use App\Models\PipelineEntry;
use App\Models\User;

beforeEach(function () {
    $owner = User::factory()->create()->assignRole('employer');
    $company = Employer::factory()->active()->for($owner)->create();
    $job = JobListing::factory()->published()->remote()->for($company)->create(['link_type' => LinkType::OnSite]);
    foreach (['Alex Ames' => 'Service writer', 'Blair Brown' => 'Lead technician', 'Chris Carden' => 'Auto sales'] as $name => $experience) {
        $candidate = User::factory()->create()->assignRole('candidate');
        $entry = ApplicationSubmission::forceCreate([
            'job_listing_id' => $job->id, 'owner_id' => $owner->id, 'user_id' => $candidate->id,
            'job_title' => $job->title, 'company_name' => $company->name,
            'applicant' => ['name' => $name, 'email' => $candidate->email, 'experience' => $experience, 'responses' => []],
        ]);
        PipelineEntry::forceCreate(['user_id' => $owner->id, 'employer_id' => $company->id,
            'application_submission_id' => $entry->id, 'job_listing_id' => $job->id, 'stage' => 'shortlisted']);
    }
    $this->actingAs($owner);
});

test('comparison follows a selection from applicants to the pipeline without selecting message recipients', function () {
    visit('/applicants')
        ->assertAttribute('#applicant-comparison', 'data-ready', '1')
        ->click('[aria-label="Compare Alex Ames"]')
        ->assertSeeIn('#applicant-comparison', '1 of 4')
        ->assertScript('!document.querySelector(".submission-panel details[open], .submission-panel input:checked")')
        ->click('.em-heading a[href$="/pipeline"]')
        ->assertAttribute('[aria-label="Compare Alex Ames"]', 'aria-pressed', 'true')
        ->click('[aria-label="Compare Blair Brown"]')
        ->click('#applicant-comparison a')
        ->assertPathIs('/applicants/compare')
        ->assertSee('Service writer')->assertSee('Lead technician')->assertSee('Not shared')
        ->check('.em-check input[type=checkbox]')->assertDontSee('Not shared')->assertSee('Lead technician')
        ->click('[aria-label="Remove Alex Ames from comparison"]')
        ->assertSee('Choose at least two people')->assertDontSee('Lead technician')
        ->assertNoJavaScriptErrors();
});

test('mobile comparison scrolls inside the table and can be cleared from the pipeline list', function () {
    visit('/pipeline?view=list')->on()->mobile()
        ->assertAttribute('#applicant-comparison', 'data-ready', '1')
        ->click('[aria-label="Compare Blair Brown"]')->assertSeeIn('#applicant-comparison', '1 of 4')
        ->click('[aria-label="Compare Alex Ames"]')->assertSeeIn('#applicant-comparison', '2 of 4')
        ->click('[aria-label="Compare Chris Carden"]')->click('#applicant-comparison a')
        ->assertSee('Service writer')
        ->assertScript('document.querySelector(".applicant-table th:nth-child(3)").getBoundingClientRect().right <= window.innerWidth')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertScript('document.querySelector(".applicant-table").scrollWidth > document.querySelector(".applicant-table").clientWidth')
        ->click('.em-heading a[href*="/pipeline"]')
        ->click('#applicant-comparison [name="clear"]')->assertDontSee('3 of 4')
        ->assertAttribute('[aria-label="Compare Alex Ames"]', 'aria-pressed', 'false')
        ->assertNoJavaScriptErrors();
});
