<?php

use App\Enums\LinkType;
use App\Models\ApplicationSubmission;
use App\Models\Employer;
use App\Models\JobListing;
use App\Models\User;

test('candidates can compare daily activity and open summary preferences from their phone', function () {
    $owner = User::factory()->create()->assignRole('employer');
    $company = Employer::factory()->active()->for($owner)->create();
    $job = JobListing::factory()->published()->for($company)->create([
        'workplace' => 'remote', 'city' => null, 'zip_code' => null, 'state_code' => null, 'link_type' => LinkType::OnSite,
    ]);
    $candidate = User::factory()->create()->assignRole('candidate');
    ApplicationSubmission::forceCreate([
        'job_listing_id' => $job->id, 'owner_id' => $owner->id, 'user_id' => $candidate->id,
        'job_title' => $job->title, 'company_name' => $company->name, 'created_at' => now()->subDays(2),
        'invitation' => 'phone', 'invited_at' => now()->subDay(), 'applicant' => ['name' => 'Private applicant'],
    ]);
    $this->actingAs($candidate);
    visit('/dashboard')->on()->mobile()->click('.portal-dock button')
        ->click('#portal-shortcuts a[href$="/applications/insights"]')->assertSee('Response rate')
        ->assertSee('100%')->assertDontSee('Private applicant')
        ->click('7 days')->assertQueryStringHas('days', '7')
        ->assertSee('Period totals')->click('Interview invitations')
        ->assertScript('document.querySelector(".growth-choices button[aria-pressed=true]").textContent.includes("Interview invitations")')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('Last week')->assertSee('Weekly job search summary')
        ->click('Summary preferences')->assertSee('Notification preferences')
        ->assertSee('Weekly job search summary')->assertNoJavaScriptErrors();
});

test('the desktop workspace links to insights without mixing private outcomes into Quick Apply', function () {
    $candidate = User::factory()->create()->assignRole('candidate');
    $candidate->applications()->create([
        'label' => 'Private position', 'status' => 'offer', 'applied_on' => now()->subDays(40)->toDateString(),
    ]);
    $this->actingAs($candidate);
    visit('/applications/board')->click('.workspace a[href$="/applications/insights"]')
        ->assertSee('No Quick Apply submissions')->assertDontSee('Private position')
        ->click('90 days')->assertQueryStringHas('days', '90')
        ->assertSeeIn('.growth-choices button[aria-pressed=true]', 'Other applications')
        ->assertSeeIn('.growth-choices button[aria-pressed=true] strong', '1')
        ->assertScript('document.querySelector(".analytics-metrics") === null')
        ->assertNoJavaScriptErrors();
});
