<?php

use App\Enums\BusinessType;
use App\Models\Employer;
use App\Models\JobListing;
use App\Models\User;

beforeEach(function () {
    $this->shops = collect(['Apex Motors', 'Canyon Auto', 'Pacific Coast Auto', 'Summit Motor Group', 'West End Automotive'])->map(function ($name, $n) {
        $company = Employer::factory()->active()->create([
            'name' => $name, 'business_type' => BusinessType::Repair, 'career_growth' => 'Training with a master technician',
            'benefits' => $n ? 'Paid holidays' : "Dental coverage\nTool allowance",
        ]);
        JobListing::factory()->published()->remote()->for($company)->create([
            'title' => $n ? 'Service Technician' : 'Service Advisor', 'pay_basis' => 'hourly', 'pay_min_cents' => 3000 + $n * 100,
        ]);

        return $company;
    });
    $this->selector = fn ($index) => '[data-compare-company="'.$this->shops[$index]->id.'"]';
});

test('a visitor can select four employers, compare differences and clear the selection', function () {
    $button = $this->selector;
    $page = visit(route('companies.index', absolute: false));
    foreach (range(0, 3) as $index) {
        $page->click($button($index))->assertAttribute($button($index), 'aria-pressed', 'true')
            ->assertSeeIn('.compare-tray', ($index + 1).' of 4');
    }
    $page->click($button(4))->assertSeeIn('.portal-toast', 'Compare up to four employers.')
        ->assertAttribute($button(4), 'aria-pressed', 'false')
        ->click('.compare-tray a')->assertPathIs('/compare/companies')
        ->assertSee('Dental coverage')->assertSee('From $33 / hr')
        ->assertSee('Training with a master technician')
        ->assertScript('document.querySelector(".company-column-controls").offsetWidth === 0')
        ->check('.comparison-tools input[type=checkbox]')->assertDontSee('Training with a master technician')
        ->assertSee('Paid holidays')->click('[aria-label="Remove Apex Motors from comparison"]')
        ->assertDontSee('Dental coverage')->assertSee('3 of 4')->press('Clear all')
        ->assertSee('No employers selected')->assertNoJavaScriptErrors();
});

test('a mobile candidate can select from career pages and directory cards and scroll within the table', function () {
    $this->actingAs(User::factory()->create()->assignRole('candidate'));
    $button = $this->selector;
    visit(route('companies.index', absolute: false))->on()->mobile()
        ->click($button(0))->assertSeeIn('.compare-tray', '1 of 4')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('[aria-label="View profile for Canyon Auto"]')->assertSeeIn('.compare-tray', '1 of 4')
        ->click($button(1))->assertSeeIn('.compare-tray', '2 of 4')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('.compare-tray a')->assertSee('Compare employers')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertScript('document.querySelector(".compare-scroll").scrollWidth > document.querySelector(".compare-scroll").clientWidth')
        ->click('[aria-label="Next employer"]')
        ->assertScript('document.querySelector(".compare-scroll").scrollLeft > 0')
        ->click('[aria-label="Previous employer"]')
        ->assertScript('document.querySelector(".compare-scroll").scrollLeft === 0')
        ->click('Add employer')->assertAttribute($button(0), 'aria-pressed', 'true')
        ->click($button(0))->assertSeeIn('.compare-tray', '1 of 4')
        ->click('.compare-clear')->assertAttribute($button(1), 'aria-pressed', 'false')
        ->assertNoJavaScriptErrors();
});
