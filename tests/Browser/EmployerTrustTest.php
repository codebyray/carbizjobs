<?php

use App\Enums\LinkType;
use App\Models\ApplicationSubmission;
use App\Models\Employer;
use App\Models\EmployerVerification;
use App\Models\JobListing;
use App\Models\User;

test('mobile visitors can inspect a verified business from the board and learn how it was reviewed', function () {
    $owner = User::factory()->create()->assignRole('employer');
    $company = Employer::factory()->active()->for($owner)->create(['name' => 'Summit Automotive']);
    $job = JobListing::factory()->remote()->published()->for($company)->create(['title' => 'Service lead', 'link_type' => LinkType::OnSite, 'apply_url' => null]);
    foreach (User::factory()->count(10)->create() as $applicant) {
        ApplicationSubmission::forceCreate([
            'job_listing_id' => $job->id, 'owner_id' => $owner->id, 'user_id' => $applicant->id,
            'job_title' => $job->title, 'company_name' => $company->name, 'created_at' => now()->subDays(10),
            'invited_at' => now()->subDays(10)->addHours(30), 'applicant' => ['name' => 'Private applicant'],
        ]);
    }
    EmployerVerification::forceCreate([
        'owner_id' => $owner->id, 'employer_id' => $company->id, 'business_name' => $company->name,
        'status' => 'approved', 'method' => 'manual', 'reviewed_at' => now(), 'expires_at' => now()->addYear(),
    ]);
    visit('/jobs')->on()->mobile()
        ->assertSeeIn('.job-row .company-name', 'Verified business')
        ->click('.job-title')->assertSeeIn('.board-dialog[open]', 'Verified business')->click('View listing')
        ->assertSeeIn('.employer-trust', 'Member since')->click('Employer details')
        ->assertSeeIn('.trust-facts', 'Valid until')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertSeeIn('.employer-trust summary', 'Usually responds within 48 hours')
        ->click('.listing-byline a')->assertSeeIn('.employer-trust', 'Verified business')
        ->click('Employer details')->assertSeeIn('.trust-facts', 'Business verification')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('.trust-facts a[href*="#employer-indicators"]')->assertSee('Usually responds')
        ->assertNoJavaScriptErrors();
});
