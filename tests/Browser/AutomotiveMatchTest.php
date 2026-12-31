<?php

use App\Models\JobListing;
use App\Models\User;

test('a candidate can see and correct an ASE gap from a mobile listing without changing the listing', function () {
    $job = JobListing::factory()->remote()->published()->create([
        'title' => 'Brake technician', 'ase_certifications' => ['A5', 'A6'], 'preferred_ase_certifications' => ['L1'],
        'vehicle_brands' => ['Ford'], 'experience_years' => 2, 'work_schedule' => 'day', 'paid_training' => true,
    ]);
    $candidate = User::factory()->create()->assignRole('candidate');
    visit('/login')->on()->mobile()
        ->type('email', $candidate->email)
        ->type('password', 'password')
        ->click('[data-test="login-button"]')
        ->assertPathIs('/dashboard')
        ->navigate('/recommendations/preferences')
        ->fill('ase_certifications', 'A5, L1')
        ->fill('experience_years', '2')
        ->fill('vehicle_brands', 'ford')
        ->check('input[value="day"]')
        ->check('input[value="paid_training"]')
        ->press('Save preferences')
        ->assertSee('Review requirements')
        ->click('.fit-details summary')
        ->assertSee('Required ASE certifications (A6)')
        ->assertSee('Preferred ASE certification (L1)')
        ->assertSee('Day shift')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('Brake technician')
        ->assertSee('Check these requirements')
        ->click('your private preferences')
        ->assertChecked('input[value="paid_training"]')
        ->fill('ase_certifications', 'A5, A6, L1')
        ->press('Save preferences')
        ->assertSee('matching details')
        ->assertDontSee('Review requirements')
        ->assertNoJavaScriptErrors()
        ->navigate('/jobs')->assertSeeIn('.job-info', 'matching details')
        ->click('.job-title')->assertSeeIn('.board-dialog', 'What matches')
        ->assertSee('Required ASE certifications (A5, A6)')
        ->assertNoJavaScriptErrors();
    expect($job->fresh()->ase_certifications)->toBe(['A5', 'A6']);
});
