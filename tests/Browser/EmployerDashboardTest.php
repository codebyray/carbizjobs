<?php

use App\Models\ApplicationSubmission;
use App\Models\Employer;
use App\Models\JobListing;
use App\Models\User;

test('employers can move between their overview and job management on mobile and desktop', function () {
    $owner = User::factory()->create()->assignRole('employer');
    $company = Employer::factory()->active()->for($owner)->create(['name' => 'Blue Ridge Motors']);
    $job = JobListing::factory()->remote()->published()->for($company)->create(['title' => 'Service advisor']);
    JobListing::factory()->remote()->published()->for($company)->create(['title' => 'Parts manager']);
    ApplicationSubmission::forceCreate([
        'owner_id' => $owner->id, 'job_listing_id' => $job->id,
        'user_id' => User::factory()->create()->assignRole('candidate')->id,
        'applicant' => ['name' => 'Casey Candidate'], 'company_name' => $company->name, 'job_title' => $job->title,
    ]);
    $this->actingAs($owner);
    $page = visit(route('dashboard', absolute: false))->on()->mobile()
        ->assertSee('Employer dashboard')->assertSee('New applications')->assertSee('Casey Candidate')
        ->assertSee('Upcoming interviews')->assertSee('Recently updated jobs');
    foreach ([375, 1024, 1440] as $width) {
        $page->resize($width, 900)
            ->assertScript('document.documentElement.scrollWidth <= window.innerWidth');
    }
    $page->resize(375, 900)->click('section[aria-label="Your jobs"] .portal-section-title a')->assertPathIs('/job-listings')
        ->assertSee('Service advisor')->assertSee('Parts manager')
        ->fill('q', 'advisor')->click('form.portal-filter button[type="submit"]')
        ->assertQueryStringHas('q', 'advisor')->assertDontSee('Parts manager')
        ->click('Reset')->assertSee('Parts manager')->assertNoJavaScriptErrors();
});
