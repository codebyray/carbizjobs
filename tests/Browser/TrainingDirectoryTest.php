<?php

use App\Models\JobListing;

test('visitors can narrow a career path to a school and reset the directory on mobile', function () {
    visit('/career-paths/technicians')->on()->mobile()
        ->click('#ev-technician a[href*="/training"]')
        ->assertPathIs('/training')
        ->assertSelected('specialty', 'ev-technician')
        ->assertSee('Santa Fe Community College')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('Trade schools')
        ->assertQueryStringHas('specialty', 'ev-technician')
        ->fill('location', 'Orlando')
        ->press('Search')
        ->assertQueryStringHas('type', 'school')
        ->assertSee('Universal Technical Institute')
        ->assertDontSee('Santa Fe Community College')
        ->click('Search nationwide')
        ->assertSee('Santa Fe Community College')
        ->click('Clear all')
        ->assertSee('Caliber Collision')
        ->assertNoJavaScriptErrors();
});

test('the job board carries the specialty and area into training without the job keyword', function () {
    visit('/jobs?category=diesel-technician&location=Denver&radius=0&q=foreman')
        ->assertPathIs('/jobs/category/diesel-technician')
        ->assertQueryStringHas('q', 'foreman')
        ->click('.board-candidate a[href*="/training"]')
        ->assertPathIs('/training')
        ->assertQueryStringHas('location', 'Denver')
        ->assertSelected('radius', '0')
        ->assertSelected('specialty', 'diesel-technician')
        ->assertSee('Lincoln Tech')
        ->assertNoJavaScriptErrors();
});

test('mobile visitors can narrow training opportunities and open the matching job', function () {
    $job = JobListing::factory()->published()->remote()->create([
        'title' => 'Junior service technician', 'program_type' => 'apprenticeship', 'program_months' => 12,
        'experience_years' => 0, 'mentorship' => true, 'paid_training' => true, 'tool_allowance' => 500,
        'pay_min_cents' => 1800, 'pay_max_cents' => 2100, 'pay_basis' => 'hourly',
        'advancement_path' => 'Move into a line technician role after shop rotations.',
    ]);
    JobListing::factory()->published()->remote()->create(['title' => 'Shop assistant', 'program_type' => 'trainee']);
    visit('/training')->on()->mobile()
        ->click('main a[href*="/apprenticeships"]')
        ->assertPathIs('/apprenticeships')
        ->assertSee('Shop assistant')
        ->click('.training-types a:first-child')
        ->assertQueryStringHas('experience', '0')
        ->assertDontSee('Shop assistant')
        ->click('.training-types a[href*="benefits=mentorship"]')
        ->select('program', 'apprenticeship')
        ->press('Search')
        ->assertQueryStringHas('benefits', 'mentorship')
        ->assertQueryStringHas('experience', '0')
        ->assertSeeIn('.training-job', 'Starting pay')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('.training-job')
        ->assertPathIs(parse_url($job->publicUrl(), PHP_URL_PATH))
        ->assertSee('12 months')->assertSee('Move into a line technician role')
        ->assertNoJavaScriptErrors();
});

test('visitors can find a training benefit and open the live listing', function () {
    $job = JobListing::factory()->published()->remote()->create(['paid_training' => true]);
    visit('/training')
        ->assertSeeIn('#training-jobs', 'Paid training')
        ->click('Employer-sponsored')
        ->assertSee('Honda PACT')
        ->assertDontSee('Lincoln Tech')
        ->click('.training-job')
        ->assertPathIs(parse_url($job->publicUrl(), PHP_URL_PATH))
        ->assertNoJavaScriptErrors();
});
