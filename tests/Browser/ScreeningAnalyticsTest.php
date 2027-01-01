<?php

use App\Enums\LinkType;
use App\Models\ApplicationSubmission;
use App\Models\Employer;
use App\Models\Finalist;
use App\Models\JobListing;
use App\Models\User;

test('owners can drill into screening results on mobile and return to the position finalists', function () {
    $owner = User::factory()->create()->assignRole('employer');
    $company = Employer::factory()->active()->for($owner)->create();
    $job = JobListing::factory()->published()->remote()->for($company)->create([
        'link_type' => LinkType::OnSite, 'title' => 'Diesel technician',
    ]);
    $candidate = User::factory()->create()->assignRole('candidate');
    $entry = ApplicationSubmission::forceCreate([
        'job_listing_id' => $job->id, 'owner_id' => $owner->id, 'user_id' => $candidate->id,
        'job_title' => $job->title, 'company_name' => $company->name, 'has_screening' => true,
        'applicant' => ['name' => 'Alex Applicant', 'email' => $candidate->email],
    ]);
    Finalist::forceCreate(['owner_id' => $owner->id, 'candidate_id' => $candidate->id,
        'job_listing_id' => $job->id, 'application_submission_id' => $entry->id]);

    $this->actingAs($owner);
    visit('/finalists')->on()->mobile()->click('Screening analytics')
        ->assertSee('Results by position')->assertDontSee('Alex Applicant')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('#positions tbody a')->assertQueryStringHas('listing', (string) $job->id)
        ->click('.analytics-period a[href*="days=7"]')->assertQueryStringHas('days', '7')
        ->assertQueryStringHas('listing', (string) $job->id)->assertSee('Time in stage')
        ->assertSee('Hiring decisions')->assertSee('With screening')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('Finalists →')->assertQueryStringHas('listing', (string) $job->id)
        ->assertSee('Alex Applicant')->assertNoJavaScriptErrors();
});
