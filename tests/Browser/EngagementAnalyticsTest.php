<?php

use App\Models\CandidateInterest;
use App\Models\Employer;
use App\Models\EmployerQuestion;
use App\Models\JobListing;
use App\Models\User;

test('mobile owners can switch engagement charts and narrow a report to one position', function () {
    $owner = User::factory()->create()->assignRole('employer');
    $candidate = User::factory()->create()->assignRole('candidate');
    $company = Employer::factory()->active()->for($owner)->create();
    $job = JobListing::factory()->remote()->published()->for($company)->create();
    $context = ['owner_id' => $owner->id, 'employer_id' => $company->id, 'job_listing_id' => $job->id];
    EmployerQuestion::forceCreate($context + ['candidate_id' => $candidate->id, 'topic' => 'equipment']);
    CandidateInterest::forceCreate($context + ['listing_published_at' => $job->published_at, 'user_id' => $candidate->id,
        'company_name' => $company->name, 'introduction' => ['name' => 'Private sender', 'body' => 'Private text']]);

    $this->actingAs($owner);
    visit('/analytics/distribution')->on()->mobile()
        ->click('.report-tabs summary')->click('.report-options a[href*="analytics/engagement"]')
        ->assertSeeIn('.report-tabs > a[aria-current]', 'Engagement')
        ->assertSee('Questions by day')->assertSee('Tools and equipment')->assertSee('Tour and visit attendance')
        ->assertDontSee('Private sender')->assertScript('document.documentElement.scrollWidth <= innerWidth')
        ->click('[aria-label="Daily activity"] button:last-child')->assertSee('Introductions by day')
        ->select('listing', (string) $job->id)->press('Filter')->assertQueryStringHas('listing', (string) $job->id)
        ->click('.analytics-period a[href*="days=7"]')->assertQueryStringHas('days', '7')
        ->assertQueryStringHas('listing', (string) $job->id)->assertDontSee('Tour and visit attendance')
        ->assertScript('document.documentElement.scrollWidth <= innerWidth')->assertNoJavaScriptErrors();
});
