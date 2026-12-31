<?php

use App\Models\JobListing;
use App\Models\User;

beforeEach(function () {
    $this->candidate = User::factory()->create()->assignRole('candidate');
    $this->candidate->forceFill(['recommendation_preferences' => ['ase_certifications' => ['A5'], 'specialties' => ['Brakes'], 'experience_years' => 1]])->save();
    $this->actingAs($this->candidate);
    $jobs = JobListing::factory()->published()->remote();
    $jobs->create(['title' => 'Brake technician', 'ase_certifications' => ['A5']]);
    $jobs->create(['title' => 'Electrical technician', 'ase_certifications' => ['A5', 'A6'], 'experience_years' => 2]);
    $jobs->create(['title' => 'Senior technician', 'ase_certifications' => ['A6'], 'experience_years' => 5, 'manufacturer_certifications' => ['Ford Master']]);
    $jobs->create(['title' => 'Shop assistant', 'preferred_ase_certifications' => ['A6']]);
});

test('a candidate can explore combinations without updating qualifications on a phone', function () {
    visit('/career-paths/technicians')->on()->mobile()->click('#automotive-technician .career-pay a[href*="skills-gap"]')
        ->assertPathIs('/skills-gap')
        ->assertSelected('role', 'automotive-technician')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertSeeIn('.gap-impact', '0')
        ->click('.gap-choices input[value="ase_certifications:a6"]')
        ->assertSeeIn('.gap-impact', '0')
        ->select('#preview-years', '2')
        ->assertSeeIn('.gap-impact', '1')
        ->click('See additional jobs')
        ->assertSeeIn('#gap-jobs', 'Electrical technician')
        ->assertDontSee('Senior technician')->assertDontSee('Shop assistant')
        ->click('.gap-choices input[value="manufacturer_certifications:ford master"]')
        ->assertSeeIn('.gap-impact', '1')
        ->select('#preview-years', '5')->assertSeeIn('.gap-impact', '2')
        ->assertSeeIn('#gap-jobs', 'Senior technician')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('#gap-preview button')->assertSeeIn('.gap-impact', '0')
        ->assertSeeIn('#gap-jobs', 'Brake technician')
        ->assertNoJavaScriptErrors();
    expect($this->candidate->fresh()->recommendation_preferences)->toBe($this->candidate->recommendation_preferences);
});

test('the candidate can load an individual opening as a scenario and switch career roles', function () {
    visit('/skills-gap')
        ->select('role', 'automotive-technician')->press('Analyze role')
        ->assertQueryStringHas('role', 'automotive-technician')
        ->assertSeeIn('.gap-filter', 'Matches now · 1')
        ->assertSeeIn('.gap-filter', 'Not enough data · 1')
        ->click('.gap-opening:nth-of-type(2) .gap-status a')
        ->assertSeeIn('.gap-impact', '1')
        ->assertSelected('#preview-years', '2')
        ->assertSeeIn('.gap-opening:nth-of-type(2)', 'Matches in preview')
        ->assertDontSee('Senior technician')
        ->assertDontSee('Brake technician')
        ->select('role', 'service-advisor')->press('Analyze role')
        ->assertSee('No openings to compare yet')
        ->assertSee('ASE C1')
        ->assertNoJavaScriptErrors();
});
