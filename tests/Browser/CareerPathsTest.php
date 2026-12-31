<?php

use App\Models\JobListing;

test('visitors find a credential and follow possible moves across departments on mobile', function () {
    visit('/jobs')->on()->mobile()
        ->click('.board-candidate a[href$="/career-paths"]')
        ->assertPathIs('/career-paths')
        ->fill('.career-search input', 'ASE A6')
        ->press('Search paths')
        ->assertQueryStringHas('q', 'ASE A6')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('.career-grid a[href$="#automotive-technician"]')
        ->assertPathIs('/career-paths/technicians')
        ->assertScript('location.hash === "#automotive-technician"')
        ->assertSee('ASE A5')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('#automotive-technician .career-next a[href="#ev-technician"]')
        ->assertScript('location.hash === "#ev-technician"')
        ->click('#ev-technician .career-next a[href$="#service-management"]')
        ->assertPathIs('/career-paths/service')
        ->assertScript('location.hash === "#service-management"')
        ->click('#service-management .career-pay .board-button')
        ->assertPathIs('/jobs/category/service-management')
        ->assertSeeIn('.all-heading h1', 'Service Management jobs')
        ->assertNoJavaScriptErrors();
});

test('desktop visitors can compare advertised pay and return to the relevant role', function () {
    JobListing::factory()->published()->remote()->count(5)->create(['pay_basis' => 'hourly', 'pay_min_cents' => 2900, 'pay_max_cents' => 4100]);
    visit('/career-paths')->assertSee('Explore by department')
        ->click('.career-grid h3 a[href$="/technicians"]')
        ->assertSeeIn('#automotive-technician', '$29 – $41')
        ->click('#automotive-technician a[href$="/salaries/automotive-technician"]')
        ->assertPathIs('/salaries/automotive-technician')
        ->assertSee('$29 – $41')
        ->click('Explore career paths')
        ->assertPathIs('/career-paths/technicians')
        ->assertScript('location.hash === "#automotive-technician"')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertNoJavaScriptErrors();
});
