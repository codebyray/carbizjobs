<?php

use App\Enums\ListingStatus;
use App\Models\Employer;
use App\Models\EmploymentType;
use App\Models\JobCategory;
use App\Models\User;

test('an employer can sign in and submit a first free listing for review', function () {
    $owner = User::factory()->create()->assignRole('employer');
    $company = Employer::factory()->active()->for($owner)->create();

    $page = visit('/login')
        ->type('email', $owner->email)
        ->type('password', 'password')
        ->click('[data-test="login-button"]')
        ->assertPathIs('/dashboard')
        ->click('.setup-next a.em-btn.primary')
        ->type('title', 'Transmission Technician')
        ->select('job_category_id', JobCategory::whereSlug('automotive-technician')->sole()->id)
        ->select('employment_type_id', EmploymentType::whereSlug('full-time')->sole()->id)
        ->click('Next · Location')
        ->select('workplace', 'remote')
        ->assertSelected('workplace', 'remote')
        ->click('Next · Pay')
        ->click('Next · Applications')
        ->type('apply_url', 'https://example.com/jobs/service')
        ->click('Save draft & preview')
        ->assertSee('Listing preview')
        ->assertSee('Transmission Technician');

    $listing = $company->jobListings()->sole();
    expect($listing->status)->toBe(ListingStatus::Draft);

    $page->click('Submit for review')
        ->assertSee('Step 4 of 4')
        ->assertSee('View submission')
        ->assertNoJavaScriptErrors();

    expect($listing->refresh()->status)->toBe(ListingStatus::Pending);
    $this->assertDatabaseCount('job_orders', 0);
});
