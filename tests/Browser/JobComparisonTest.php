<?php

use App\Models\JobListing;
use App\Models\User;

beforeEach(function () {
    $this->one = JobListing::factory()->published()->remote()->create([
        'title' => 'Brake Technician', 'pay_basis' => 'hourly', 'pay_min_cents' => 3200,
        'guaranteed_hours' => 35, 'ase_certifications' => ['A5', 'A6'], 'work_schedule' => 'day', 'paid_training' => true,
    ]);
    $this->two = JobListing::factory()->published()->remote()->create([
        'title' => 'Service Advisor', 'pay_basis' => 'annual', 'pay_min_cents' => 7000000,
        'work_schedule' => 'day', 'sign_on_bonus' => 1000, 'paid_training' => false,
    ]);
    $this->firstButton = '.job-quick-actions [data-compare="direct-'.$this->one->id.'"]';
    $this->secondButton = '.job-quick-actions [data-compare="direct-'.$this->two->id.'"]';
});

test('visitors can compare from results and a preview, highlight differences, remove and clear', function () {
    visit('/jobs')->click($this->firstButton)
        ->assertAttribute($this->firstButton, 'aria-pressed', 'true')
        ->assertSeeIn('.compare-tray', '1 of 3')
        ->click('.job-row:has('.$this->secondButton.') .job-title')
        ->click('.board-dialog[open] .compare-toggle')
        ->assertSeeIn('.board-dialog[open] .portal-toast', 'Job added to comparison.')
        ->click('.board-dialog[open] .dismiss')
        ->assertSeeIn('.compare-tray', '2 of 3')
        ->click('.compare-tray a')
        ->assertPathIs('/jobs/compare')
        ->assertSee('35 per week')
        ->assertSee('Day shift')
        ->check('.comparison-tools input[type=checkbox]')
        ->assertDontSee('Day shift')
        ->assertSee('35 per week')
        ->click('[aria-label="Remove Service Advisor from comparison"]')
        ->assertDontSee('Service Advisor')
        ->assertSee('Brake Technician')
        ->press('Clear all')
        ->assertSee('No jobs selected')
        ->assertNoJavaScriptErrors();
});

test('mobile candidates can combine a listing with a saved job and save without losing the table', function () {
    $candidate = User::factory()->create()->assignRole('candidate');
    $this->two->saves()->create(['user_id' => $candidate->id]);
    $this->actingAs($candidate);
    visit(parse_url($this->one->publicUrl(), PHP_URL_PATH))->on()->mobile()
        ->click('.listing-actions .compare-toggle')
        ->assertSeeIn('.compare-tray', '1 of 3')
        ->click('View saved jobs')
        ->assertScript('document.querySelector(".compare-tray").getBoundingClientRect().bottom <= document.querySelector(".portal-dock").getBoundingClientRect().top')
        ->click('.listing-line .compare-toggle')
        ->assertSeeIn('.compare-tray', '2 of 3')
        ->click('.compare-tray a')
        ->assertSee('Compare jobs')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertScript('document.querySelector(".compare-scroll").scrollWidth > document.querySelector(".compare-scroll").clientWidth')
        ->click('.compare-scroll td:nth-child(2) .job-save-action')
        ->assertSeeIn('.portal-toast', 'Job saved.')
        ->assertSee('2 of 3')
        ->assertSee('Service Advisor')
        ->assertNoJavaScriptErrors();
    expect($candidate->savedJobs()->count())->toBe(2);
});
