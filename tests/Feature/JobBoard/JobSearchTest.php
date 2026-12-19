<?php

use App\Enums\Workplace;
use App\Livewire\JobBoard;
use App\Models\ExternalJob;
use App\Models\JobListing;
use App\Models\JobSource;
use App\Support\JobFacets;
use App\Support\JobLocation;
use Database\Seeders\JobBoardSeeder;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(JobBoardSeeder::class);
});

test('the home bar and all jobs sidebar accept the same filters and department links', function () {
    $this->artisan('jobs:demo')->assertSuccessful();
    $params = ['department' => 'service,technicians', 'type' => 'full-time,contract', 'states' => 'CO,CA'];
    foreach (['home', 'jobs.index'] as $page) {
        $this->get(route($page, $params))->assertOk()
            ->assertSee($page === 'home' ? 'Filter by' : 'All jobs')
            ->assertSee('3 jobs found')->assertSee('Remove Colorado')->assertSee('Remove Service')
            ->assertSee('Summit Motor Group')->assertSee('Warranty Administrator')
            ->assertDontSee('Lone Star Fleet');
    }
    $this->get(route('jobs.department', ['department' => 'service', 'type' => 'contract']))
        ->assertRedirect(route('jobs.index', ['department' => 'service', 'type' => 'contract']));
    foreach ([
        'sales-department' => 'sales',
        'parts-department' => 'parts',
        'service-department' => 'service',
        'admin-office-department' => 'accounting-office',
        'it-tech-department' => 'marketing-technology',
    ] as $old => $new) {
        $this->get(route('jobs.department', $old))->assertRedirect(route('jobs.index', ['department' => $new]));
    }
    $this->get(route('jobs.department', 'unknown'))->assertNotFound();
});

test('counts respect other filters and removing a selection preserves the rest', function () {
    $this->artisan('jobs:demo')->assertSuccessful();
    Livewire::test(JobBoard::class)
        ->set('department', 'service,technicians')
        ->assertSee('6 jobs found')
        ->assertViewHas('facets', fn (JobFacets $facets) => $facets->counts['type']['full-time'] === 5
            && $facets->counts['type']['contract'] === 1
            && $facets->counts['department']['parts'] === 2)
        ->set('type', 'contract')->assertSee('1 job found')
        ->assertViewHas('facets', fn (JobFacets $facets) => $facets->counts['department']['technicians'] === 0
            && $facets->counts['department']['service'] === 1 && $facets->counts['type']['full-time'] === 5)
        ->call('removeFilter', 'department', 'service')
        ->assertSet('department', 'technicians')->assertSet('type', 'contract')->assertSee('No jobs match')
        ->call('removeFilter', 'type', 'contract')->assertSee('2 jobs found')
        ->set('workplace', 'onsite,hybrid')->set('states', 'TX,CO')->set('sort', 'oldest')
        ->call('clearFilters')->assertSet('sort', 'newest')->assertSet('states', '')->assertSee('17 jobs found');
});

test('several states count remote eligibility once and exclude ineligible and duplicate listings', function () {
    $remote = ['workplace' => Workplace::Remote, 'zip_code' => null, 'city' => null, 'state_code' => null];
    JobListing::factory()->published()->create($remote + ['title' => 'National role', 'deduplication_key' => 'same']);
    JobListing::factory()->published()->create($remote + ['title' => 'Local role', 'eligible_states' => ['TX', 'AZ']]);
    JobListing::factory()->published()->create($remote + ['title' => 'Restricted role', 'eligible_states' => ['NY']]);
    JobListing::factory()->create($remote + ['title' => 'Private draft']);
    $source = JobSource::factory()->create(['is_enabled' => true]);
    ExternalJob::factory()->for($source, 'source')->create($remote + ['title' => 'Duplicate', 'deduplication_key' => 'same']);

    Livewire::test(JobBoard::class)->set('states', 'TX,AZ')->assertSee('2 jobs found')
        ->assertSee('National role')->assertSee('Local role')->assertDontSee('Restricted role')
        ->assertDontSee('Duplicate')->assertDontSee('Private draft')
        ->assertViewHas('facets', fn ($facets) => $facets->counts['states']['TX'] === 2
            && $facets->counts['states']['NY'] === 2 && $facets->counts['workplace']['remote'] === 2);
});

test('keyword tokens match across public fields and pay thresholds use the listed starting rate', function () {
    $this->artisan('jobs:demo')->assertSuccessful();
    Livewire::test(JobBoard::class)->set('keywords', 'Summit technician')->call('search')
        ->assertSee('1 job found')->assertSee('Summit Motor Group')
        ->set('keywords', 'Denver technician')->call('search')->assertSee('1 job found')
        ->set('keywords', '%')->call('search')->assertSee('No jobs match')
        ->call('clearFilters')->set('pay', 'hourly-30')->assertSee('3 jobs found')
        ->assertSee('Lone Star Fleet')->assertDontSee('Northline Motors')
        ->set('category', 'diesel-technician')->assertSee('1 job found')
        ->set('pay', 'hourly-40')->assertSee('No jobs match')
        ->call('clearFilters')->set('pay', 'annual-100000')->assertSee('2 jobs found')
        ->assertSee('Canyon Auto Group')->assertDontSee('Blue Ridge Motors');
});

test('nearest ordering is applied before pagination with separate pages and reset on a filter change', function () {
    $near = ['zip_code' => '80202', 'city' => 'Denver', 'state_code' => 'CO'];
    $far = ['zip_code' => '80014', 'city' => 'Aurora', 'state_code' => 'CO'];
    $source = JobSource::factory()->create(['is_enabled' => true]);
    JobListing::factory()->published()->create($near + ['title' => 'Near direct']);
    ExternalJob::factory()->for($source, 'source')->create($near + ['title' => 'Near partner']);
    JobListing::factory()->published()->count(10)->create($far + ['title' => 'Far direct']);
    ExternalJob::factory()->for($source, 'source')->count(10)->create($far + ['title' => 'Far partner']);

    Livewire::test(JobBoard::class)->set('location', '80202')->set('sort', 'nearest')
        ->assertSeeInOrder(['Near direct', 'Far direct', 'Near partner', 'Far partner'])
        ->assertSee('Under 1 mi')->assertSee('10.5 mi')
        ->call('setPage', 2, 'directPage')->assertDontSee('Near direct')->assertSee('Near partner')
        ->call('setPage', 2, 'partnerPage')->assertDontSee('Near partner')
        ->set('radius', '5')->assertSee('2 jobs found')
        ->assertSee('Near direct')->assertSee('Near partner')->assertDontSee('Far direct')->assertDontSee('Far partner')
        ->set('location', 'Colorado')->assertSet('sort', 'newest')->assertDontSee('Nearest');
});

test('suggestions retain leading zeros and support city aliases and state qualifiers', function () {
    expect(JobLocation::suggestions('D'))->toBe([])
        ->and(JobLocation::suggestions('Denver')[0]['value'])->toBe('Denver, CO')
        ->and(JobLocation::suggestions('07030')[0]['value'])->toBe('07030')
        ->and(JobLocation::suggestions('Den, CO')[0]['value'])->toBe('Denver, CO');
    JobListing::factory()->published()->create(['zip_code' => '08088', 'city' => 'Southampton', 'state_code' => 'NJ']);
    Livewire::test(JobBoard::class)->set('location', 'Shamong NJ')->assertSee('1 job found')
        ->set('radius', '0')->assertSee('1 job found')
        ->set('location', 'Shamong, NY')->assertSee('No jobs match');
});
