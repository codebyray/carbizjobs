<?php

use App\Models\JobListing;
use App\Models\User;

test('candidates can save a listing and remove it from their dashboard', function () {
    $candidate = User::factory()->create()->assignRole('candidate');
    $job = JobListing::factory()->remote()->published()->create();
    $this->actingAs($candidate);

    $page = visit('/jobs')
        ->click('.job-title')
        ->assertSeeIn('.board-dialog', $job->title)
        ->click('.preview-view')
        ->assertPathIs(parse_url($job->publicUrl(), PHP_URL_PATH))
        ->click('.job-save-action')
        ->assertSeeIn('.job-save-action', 'Remove saved job')
        ->assertSeeIn('.portal-toast', 'Job saved.')
        ->assertScript('document.querySelector(".portal-toast").getBoundingClientRect().right > window.innerWidth - 50')
        ->assertScript('document.querySelector(".portal-toast").getBoundingClientRect().top < 100')
        ->click('[aria-label="Dismiss notification"]')
        ->assertMissing('.portal-toast');

    expect($candidate->savedJobs()->count())->toBe(1);

    $page->click('View saved jobs')
        ->assertSee($job->title)
        ->click('button[title="Remove from saved jobs"]')
        ->assertSee('No saved jobs yet')
        ->assertNoJavaScriptErrors();

    expect($candidate->savedJobs()->exists())->toBeFalse();
});

test('mobile visitors can cancel a report without losing the job preview', function () {
    $job = JobListing::factory()->remote()->published()->create();

    visit('/jobs')->on()->mobile()
        ->click('.job-title')
        ->click('.board-dialog .job-report-action')
        ->assertSeeIn('#report-job-title', $job->title)
        ->select('reason', 'broken')
        ->assertSelected('reason', 'broken')
        ->click('#job-report .em-row [data-cancel]')
        ->assertMissing('#job-report')
        ->assertVisible('.board-dialog')
        ->assertPathIs('/jobs')
        ->assertNoJavaScriptErrors();

    $this->assertDatabaseCount('job_reports', 0);
});

test('candidates can search and bookmark a matching job from Livewire results', function () {
    $candidate = User::factory()->create()->assignRole('candidate');
    $this->actingAs($candidate);
    $match = JobListing::factory()->remote()->published()->create(['title' => 'Transmission Specialist']);
    JobListing::factory()->remote()->published()->create(['title' => 'Parts Manager']);

    visit('/jobs')
        ->assertSee('Parts Manager')
        ->type('.board-search input[aria-label="Job title, keyword or company"]', 'Transmission')
        ->click('.board-search button[type="submit"]')
        ->assertQueryStringHas('q', 'Transmission')
        ->assertDontSee('Parts Manager')
        ->assertSeeIn('.job-title', $match->title)
        ->click('.job-save')
        ->assertAttribute('.job-save', 'aria-pressed', 'true')
        ->assertSeeIn('.portal-toast', 'Job saved.')
        ->assertNoJavaScriptErrors();

    expect($candidate->savedJobs()->sole()->job_listing_id)->toBe($match->id);
});
