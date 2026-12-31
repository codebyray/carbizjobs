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
