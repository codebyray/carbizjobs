<?php

use App\Models\JobAlert;
use App\Models\JobListing;
use App\Models\User;

beforeEach(function () {
    JobListing::factory()->remote()->published()->create([
        'title' => 'Entry technician', 'program_type' => 'apprenticeship', 'experience_years' => 0, 'pay_basis' => 'flat_rate',
        'work_schedule' => 'day', 'weekends' => 'none', 'paid_training' => true,
    ]);
    JobListing::factory()->remote()->published()->create(['title' => 'Other opening']);
});

test('any distance removes the radius on mobile and carries into alerts', function () {
    $this->actingAs(User::factory()->create()->assignRole('candidate'));
    visit('/?location=92555')->on()->mobile()
        ->assertSelected('.search-radius select', '25')
        ->select('.search-radius select', 'any')
        ->assertQueryStringHas('radius', 'any')
        ->assertSeeIn('.search-summary', '2 jobs found')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('Get alerts for this search')
        ->assertSelected('radius', 'any')->assertSee('2 jobs match now')
        ->assertNoJavaScriptErrors();
});

test('advanced selections survive the journey from the home board to a saved alert', function () {
    $this->actingAs(User::factory()->create()->assignRole('candidate'));

    visit('/')
        ->click('.advanced-trigger')
        ->assertVisible('#advanced-filters')
        ->select('experience', '0')
        ->check('input[value="apprenticeship"]')
        ->check('input[value="flat_rate"]')
        ->check('input[value="paid_training"]')
        ->click('#advanced-filters button[type=submit]')
        ->assertQueryStringHas('experience', '0')
        ->assertQueryStringHas('benefits', 'paid_training')
        ->assertSeeIn('.search-summary', '1 job found')
        ->assertDontSee('Other opening')
        ->click('.board-nav nav > a:first-child')
        ->assertPathIs('/jobs')
        ->assertSeeIn('.search-summary', 'Flat rate')
        ->click('Get alerts for this search')
        ->assertSelected('experience', '0')
        ->assertChecked('input[value="apprenticeship"]')
        ->assertChecked('input[value="paid_training"]')
        ->assertSee('1 job matches now')
        ->check('input[value="relocation_assistance"]')
        ->assertSee('0 jobs match now')
        ->uncheck('input[value="relocation_assistance"]')
        ->assertSee('1 job matches now')
        ->press('Create alert')
        ->assertSee('View matches')
        ->assertNoJavaScriptErrors();

    expect(JobAlert::sole()->filters)->toEqual(['experience' => '0', 'compensation' => 'flat_rate', 'benefits' => 'paid_training', 'program' => 'apprenticeship']);
});

test('mobile users can cancel, apply, remove and reset the advanced filters independently', function () {
    visit('/jobs?workplace=remote')->on()->mobile()
        ->click('.all-heading .mobile-filters')
        ->click('.advanced-trigger')
        ->assertScript('document.querySelector("#advanced-filters").scrollWidth <= document.querySelector("#advanced-filters").clientWidth')
        ->check('input[name="schedule[]"][value="day"]')
        ->check('input[name="weekends[]"][value="none"]')
        ->press('Apply filters')
        ->assertQueryStringHas('weekends', 'none')
        ->assertSeeIn('.search-summary', '1 job found')
        ->assertVisible('.search-summary')
        ->click('.all-heading .mobile-filters')
        ->click('.advanced-trigger')
        ->press('Reset')
        ->click('#advanced-filters [data-cancel]')
        ->assertSeeIn('.search-summary', 'Day shift')
        ->click('[aria-label="Remove Day shift"]')
        ->assertDontSeeIn('.search-summary', 'Day shift')
        ->click('.advanced-trigger')
        ->assertChecked('input[name="weekends[]"][value="none"]')
        ->press('Reset')
        ->press('Apply filters')
        ->assertSeeIn('.search-summary', '2 jobs found')
        ->assertSeeIn('.search-summary', 'Remote')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertNoJavaScriptErrors();
});
