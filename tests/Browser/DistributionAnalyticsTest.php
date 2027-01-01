<?php

use App\Models\Employer;
use App\Models\JobListing;
use App\Models\User;

test('an owner can compare distribution outcomes and switch reporting periods on mobile', function () {
    $owner = User::factory()->create()->assignRole('employer');
    $company = Employer::factory()->active()->for($owner)->create();
    $job = JobListing::factory()->published()->remote()->for($company)->create();
    $this->get($company->publicUrl())->assertOk();
    $this->get($job->publicUrl('company'))->assertOk();

    $this->actingAs($owner);
    visit('/job-marketing')->on()->mobile()->click('Distribution analytics')
        ->assertSee('Career page visits')->assertSee('Widget loads')->assertSee('Jobs by source')
        ->assertSee('Company interest')
        ->assertScript('document.querySelector(".distribution-interest dt").getBoundingClientRect().left === document.querySelector("#company-interest").getBoundingClientRect().left')
        ->click('[aria-label="Choose activity"] button:last-child')->assertSee('Widget layouts')->assertSee('Loads by day')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('Hiring outcomes')->assertSee('Hired')
        ->select('listing', (string) $job->id)->press('Filter')
        ->assertQueryStringHas('listing', (string) $job->id)
        ->click('.analytics-period a[href*="days=7"]')->assertQueryStringHas('days', '7')
        ->assertSee('Show company visits and widget loads')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertNoJavaScriptErrors();
});

test('company interest metrics have aligned insets and three columns on desktop', function () {
    $owner = User::factory()->create()->assignRole('employer');
    Employer::factory()->active()->for($owner)->create();
    $this->actingAs($owner);

    visit('/analytics/distribution')->assertSee('Company interest')
        ->assertScript('document.querySelector(".distribution-interest dt").getBoundingClientRect().left === document.querySelector("#company-interest").getBoundingClientRect().left')
        ->assertScript('new Set(Array.from(document.querySelectorAll(".distribution-interest dt"), label => label.getBoundingClientRect().top)).size === 1')
        ->assertNoJavaScriptErrors();
});
