<?php

use App\Models\JobListing;
use App\Models\State;
use App\Models\ZipCode;

test('visitors can browse salary guides and compare flagged hours with clock hours on a phone', function () {
    State::insert(['code' => 'CA', 'name' => 'California']);
    ZipCode::insert(['code' => '92555', 'city' => 'Moreno Valley', 'state_code' => 'CA', 'aliases' => '[]']);
    JobListing::factory()->published()->count(5)->create(['pay_basis' => 'hourly', 'pay_min_cents' => 2900, 'pay_max_cents' => 4100]);
    JobListing::factory()->published()->count(5)->create(['pay_basis' => 'flat_rate', 'pay_min_cents' => 3700, 'pay_max_cents' => 4800]);

    visit('/jobs')->on()->mobile()->click('.board-candidate .salary-link')
        ->assertPathIs('/salaries')
        ->select('role', 'automotive-technician')->select('state', 'california')
        ->press('View pay')->assertPathIs('/salaries/automotive-technician/california')
        ->assertSee('$29 – $41')->assertSee('$37 – $48')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertSeeIn('.salary-result', 'Enter both rates and weekly hours to compare.')
        ->fill('hourlyRate', '32.50')->fill('flatRate', '40')->fill('flatHours', '30')
        ->assertSee('Hourly pays $100.00 more this week.')
        ->fill('flatHours', '35')->assertSee('Flat rate pays $100.00 more this week.')
        ->fill('flatHours', '32.5')->assertSee('Both plans pay the same this week.')
        ->click('Moreno Valley')->assertPathIs('/salaries/automotive-technician/california/moreno-valley')
        ->assertNoJavaScriptErrors();
});

test('annual, flat rate and hourly cards fit the desktop guide', function () {
    foreach (['hourly' => 3200, 'flat_rate' => 4000, 'annual' => 7000000] as $basis => $min) {
        JobListing::factory()->published()->remote()->count(5)->create(['pay_basis' => $basis, 'pay_min_cents' => $min, 'pay_max_cents' => $min * 1.25]);
    }
    visit('/salaries/automotive-technician')->assertSee('$70,000 – $87,500')
        ->assertSee('per clock hour')->assertSee('per flagged hour')
        ->assertSeeIn('.salary-result', 'Enter both rates and weekly hours to compare.')
        ->fill('hourlyRate', '32.50')->fill('flatRate', '40')->fill('flatHours', '35')
        ->assertSee('Flat rate pays $100.00 more this week.')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertNoJavaScriptErrors();
});
