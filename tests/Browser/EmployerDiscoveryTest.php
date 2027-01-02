<?php

use App\Models\Employer;
use App\Models\EmployerReputation;
use App\Models\JobListing;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->shop = Employer::factory()->active()->create([
        'name' => 'Summit Automotive',
        'workplace_profile' => ['service_bays' => 2],
        'career_locations' => [[
            'name' => 'Valley service center', 'city' => 'Denver', 'state' => 'CO', 'zip' => '80202',
            'workplace' => ['climate' => 'both', 'service_bays' => 12, 'features' => ['lifts', 'ase_support']],
        ]],
    ]);
    EmployerReputation::forceCreate([
        'employer_id' => $this->shop->id, 'owner_id' => $this->shop->user_id, 'business_name' => $this->shop->name,
        'version' => Str::uuid()->toString(), 'totals' => [],
        'published' => ['distribution' => [1 => 0, 0, 0, 7, 3], 'history' => [], 'categories' => ['overall' => ['count' => 10, 'average' => 4.3]]],
    ]);
    $other = Employer::factory()->active()->create(['name' => 'Valley Motors', 'workplace_profile' => ['features' => ['lifts']]]);
    foreach ([$this->shop, $other] as $company) {
        JobListing::factory()->published()->remote()->for($company)->create(['preferred_specialties' => ['Diesel repair'], 'vehicle_brands' => ['Ford']]);
    }
});

test('mobile visitors can combine opening, hiring and site filters, compare and inspect the matching shop', function () {
    visit(route('companies.index', absolute: false))->on()->mobile()
        ->click('.company-discovery summary')->select('rating', '4')->select('climate', 'both')
        ->fill('specialty', 'Diesel')->fill('brand', 'Ford')->select('service_bays', '10')
        ->check('input[value="lifts"]')->check('input[value="ase_support"]')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->press('Apply filters')->assertSee('Workplace match · Valley service center')
        ->assertSee('1 matching job')->assertDontSee('Valley Motors')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('[data-compare-company]')->assertSeeIn('.compare-tray', '1 of 4')
        ->click('.company-site-match')->assertSeeIn('#facilities-1[open]', 'ASE exam reimbursement')
        ->assertNoJavaScriptErrors();
});

test('visitors can remove individual criteria and retain the rest when sorting', function () {
    visit(route('companies.index', absolute: false))->click('.company-discovery summary')
        ->check('input[value="lifts"]')->check('input[value="ase_support"]')
        ->press('Apply filters')->assertSee('1 company')->assertDontSee('Valley Motors')
        ->click('[aria-label="Remove filter ASE exam reimbursement"]')->assertSee('2 companies')
        ->select('sort', 'rating')->assertSee('Workplace match · Main workplace')
        ->assertSeeIn('.discovery-chips', 'Vehicle lifts')->click('.company-discovery summary')
        ->assertChecked('input[value="lifts"]')->assertNotChecked('input[value="ase_support"]')
        ->click('Reset advanced filters')->assertSee('2 companies')->assertDontSee('Workplace match')
        ->assertNoJavaScriptErrors();
});
