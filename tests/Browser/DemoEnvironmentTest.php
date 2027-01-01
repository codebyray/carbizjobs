<?php

use App\Models\ApplicationSubmission;
use App\Models\Employer;
use App\Models\JobListing;
use App\Models\User;

beforeEach(function () {
    config(['app.show_environment_banner' => true]);
});

test('a candidate can apply to a sample from the mobile job board in staging', function () {
    $owner = User::factory()->create()->assignRole('employer');
    $company = Employer::factory()->active()->for($owner)->create();
    $job = JobListing::factory()->published()->remote()->for($company)->create(['apply_url' => 'https://carbizjobs.invalid/technician']);
    $this->actingAs(User::factory()->create()->assignRole('candidate'));
    $this->app->detectEnvironment(fn () => 'staging');

    visit('/jobs')->on()->mobile()
        ->assertSeeIn('.environment-banner', 'Staging environment')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('.job-title')
        ->click('.board-dialog .board-button')
        ->assertSee('Quick Apply')
        ->assertSeeIn('.portal-topbar', 'Staging environment')
        ->assertScript('document.querySelector(".environment-banner").getBoundingClientRect().bottom <= document.querySelector(".portal-context").getBoundingClientRect().top')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->fill('experience', 'Fictional automotive experience')
        ->press('Review application')
        ->check('input[name="consent"]')
        ->press('Submit application')
        ->assertSee('Submitted applications')
        ->assertSeeIn('.portal-toast', 'Application submitted.')
        ->assertNoJavaScriptErrors();

    expect(ApplicationSubmission::sole()->job_listing_id)->toBe($job->id);
});

test('the dev banner spans both sign-in panels without covering the login form', function () {
    $this->app->detectEnvironment(fn () => 'dev');
    visit('/login')
        ->assertSeeIn('.environment-banner', 'Dev environment')
        ->assertScript('document.querySelector(".environment-banner").offsetWidth === document.documentElement.clientWidth')
        ->assertScript('document.querySelector(".environment-banner").getBoundingClientRect().bottom <= document.querySelector("main").getBoundingClientRect().top')
        ->assertVisible('input[name="email"]')
        ->assertNoJavaScriptErrors();
});
