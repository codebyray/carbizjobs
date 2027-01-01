<?php

use App\Models\ApplicationSubmission;
use App\Models\Employer;
use App\Models\Interview;
use App\Models\JobListing;
use App\Models\User;

test('candidates can open their application timeline and check their interview schedule from the overview', function () {
    $candidate = User::factory()->create(['name' => 'Casey Candidate', 'onboarding_dismissed_at' => now()])->assignRole('candidate');
    $owner = User::factory()->create()->assignRole('employer');
    $company = Employer::factory()->active()->for($owner)->create(['name' => 'Apex Automotive']);
    $job = JobListing::factory()->remote()->published()->for($company)->create(['title' => 'Automotive service technician']);
    $entry = ApplicationSubmission::forceCreate([
        'owner_id' => $owner->id, 'job_listing_id' => $job->id, 'user_id' => $candidate->id,
        'applicant' => ['name' => $candidate->name, 'email' => $candidate->email], 'company_name' => $company->name, 'job_title' => $job->title,
        'invited_at' => now(), 'invitation' => 'video', 'reviewed_at' => now(), 'replied_at' => now(), 'interview_reply' => 'interested',
    ]);
    $meeting = Interview::forceCreate([
        'application_submission_id' => $entry->id, 'job_listing_id' => $job->id, 'status' => 'confirmed',
        'starts_at' => now()->addDays(2), 'active_until' => now()->addDays(2)->addHour(), 'duration' => 60,
        'timezone' => 'America/Denver', 'format' => 'video', 'location' => 'https://example.com/private', 'slots' => [],
    ]);
    $this->actingAs($candidate);
    $page = visit('/dashboard')->on()->mobile()
        ->assertSee('Recent applications')->assertSee('Upcoming interviews')->assertSee('Video call')
        ->assertSee('Welcome, Casey')->assertSee('Job workspace')->assertSee('Search insights');
    foreach ([375, 1024, 1440] as $width) {
        $page->resize($width, 900)
            ->assertScript('document.documentElement.scrollWidth <= window.innerWidth');
    }
    $page->resize(375, 900)->click('.submission-row')->assertPathIs('/submitted-applications/'.$entry->id)
        ->assertSee('Application timeline')->assertNoJavaScriptErrors();
    visit('/dashboard')->on()->mobile()->click('.portal-columns a[href$="/interviews/'.$meeting->id.'"]')
        ->assertPathIs('/interviews/'.$meeting->id)->assertNoJavaScriptErrors();
});
