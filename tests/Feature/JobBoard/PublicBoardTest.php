<?php

use App\Enums\LinkType;
use App\Enums\Workplace;
use App\Livewire\JobBoard;
use App\Models\ExternalJob;
use App\Models\JobClick;
use App\Models\JobListing;
use App\Models\JobSource;
use App\Models\User;
use App\Models\ZipCode;
use Database\Seeders\JobBoardSeeder;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Livewire\Livewire;

test('empty boards give an employer a next step', function () {
    $this->get(route('home'))->assertOk()->assertSee('No openings just yet')
        ->assertSee('images/logo.png')->assertSee('images/logo_white.png')
        ->assertDontSee('Summit Motor Group');
});

test('sample board is ordered, searchable, filterable and removable without touching unrelated jobs', function () {
    $this->seed(JobBoardSeeder::class);
    $this->artisan('jobs:demo')->assertSuccessful();
    $this->artisan('jobs:demo')->assertSuccessful();
    $this->artisan('jobs:demo --profiles-only')->assertSuccessful();
    $this->get(route('companies.show', 'summit-motor-group'))->assertOk()->assertSee('Annual tool allowance')
        ->assertSee('Automotive Technician')->assertSee('noindex, follow');
    $this->assertDatabaseCount('job_listings', 13);
    $this->assertDatabaseCount('external_jobs', 4);

    $this->get(route('jobs.index'))->assertOk()->assertSeeInOrder([
        'Featured jobs', 'Summit Motor Group', 'Posted on Car Business Jobs', 'Blue Ridge Motors',
        'From other job boards', 'Lone Star Fleet',
    ])->assertSee('Sample listing for local preview')->assertDontSee('https://carbizjobs.invalid/');

    Livewire::test(JobBoard::class)
        ->set('keywords', 'technician')->call('search')
        ->assertSee('4 jobs found')->assertSee('aria-label="Diesel Technician"', false)->assertSee('Service Manager')->assertDontSee('Automotive Detailer')
        ->set('location', 'Denver, CO')->call('search')->assertSee('1 job found')
        ->assertDontSee('aria-label="Diesel Technician"', false)->assertSee('Summit Motor Group')
        ->call('clearFilters')->set('department', 'service')->assertSee('4 jobs found')
        ->set('type', 'contract')->assertSee('Warranty Administrator')->assertSee('1 job found')
        ->set('workplace', 'remote')->assertSee('No jobs match')
        ->call('clearFilters')->set('location', '92101')->call('search')->assertSee('2 jobs found')
        ->set('posted', '1')->assertSee('1 job found')
        ->call('clearFilters')->set('location', 'Arizona')->call('search')->assertSee('3 jobs found')
        ->set('sort', 'oldest')->assertSee('F&amp;I Manager', false);

    $this->get(route('jobs.out', ['direct', JobListing::first()->id]))->assertNotFound();
    $another = JobListing::factory()->published()->create();
    $this->artisan('jobs:demo --remove')->assertSuccessful();
    expect(JobListing::sole()->is($another))->toBeTrue();
    $this->assertDatabaseCount('external_jobs', 0);
    $this->assertDatabaseCount('job_orders', 0);
    $this->assertDatabaseCount('job_promotions', 0);
    $this->assertDatabaseCount('users', 1);
});

test('public searches conceal employer branding and exclude drafts, withdrawn and expired openings', function () {
    $this->seed(JobTaxonomySeeder::class);
    $remote = ['workplace' => Workplace::Remote, 'zip_code' => null, 'state_code' => null, 'city' => null];
    $job = JobListing::factory()->published()->create($remote + ['is_confidential' => true, 'link_type' => LinkType::Details]);
    $job->employer->update(['name' => 'Hidden Dealer', 'logo_path' => 'private-logo.svg']);
    JobListing::factory()->create($remote + ['title' => 'Draft job']);
    JobListing::factory()->published()->create($remote + ['published_at' => now()->subMonths(2), 'title' => 'Expired job']);
    $source = JobSource::factory()->create(['is_enabled' => true]);
    ExternalJob::factory()->for($source, 'source')->create($remote + ['withdrawn_at' => now(), 'title' => 'Withdrawn job']);

    $this->get(route('home'))->assertOk()->assertSee('Confidential')->assertSee('View job details')
        ->assertDontSee('Hidden Dealer')->assertDontSee('private-logo.svg')
        ->assertDontSee('Draft job')->assertDontSee('Expired job')->assertDontSee('Withdrawn job');
    $this->get(route('home', ['q' => 'Hidden Dealer']))->assertSee('No jobs match');
});

test('application links recheck public visibility and associate clicks with their listings', function () {
    $this->seed(JobTaxonomySeeder::class);
    $remote = ['workplace' => Workplace::Remote, 'zip_code' => null, 'state_code' => null, 'city' => null];
    $job = JobListing::factory()->published()->create($remote);
    $source = JobSource::factory()->create(['is_enabled' => true]);
    $external = ExternalJob::factory()->for($source, 'source')->create($remote);
    $directUrl = route('jobs.out', ['direct', $job->id]);
    $externalUrl = route('jobs.out', ['partner', $external->id]);

    $this->get($directUrl)->assertRedirect($job->apply_url);
    $user = User::factory()->create();
    $this->actingAs($user)->get($externalUrl)->assertRedirect($external->apply_url);

    expect($job->clicks()->sole()->visitor_id)->not->toBeNull()
        ->and($external->clicks()->sole()->user->is($user))->toBeTrue();

    $job->delete();
    $source->is_enabled = false;
    $source->save();
    $this->get($directUrl)->assertNotFound();
    $this->get($externalUrl)->assertNotFound();
    expect(JobClick::count())->toBe(2);
});

test('demo logins reach the correct verified dashboards and can be removed', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->artisan('users:demo')->assertSuccessful();
    try {
        $blocks = explode("\n\n", trim(file_get_contents(storage_path('framework/testing/demo-logins.txt'))));
        array_shift($blocks);
        expect($blocks)->toHaveCount(3);
        foreach ($blocks as $block) {
            [$role, $email, $password] = explode("\n", $block);
            $this->post(route('login.store'), compact('email', 'password'))->assertSessionHasNoErrors();
            expect(auth()->user()->hasExactRoles([strtolower($role)]))->toBeTrue();
            $this->followingRedirects()->get(route('dashboard'))->assertOk()->assertSeeText($role.' dashboard');
            $this->post(route('logout'));
        }
    } finally {
        $this->artisan('users:demo --remove')->assertSuccessful();
    }
    $this->assertDatabaseCount('users', 0);
});

test('distance limits both job sources across state lines and preserves leading zero ZIPs', function () {
    $this->seed(JobBoardSeeder::class);
    JobListing::factory()->published()->create([
        'title' => 'Hoboken opening', 'zip_code' => '07030', 'city' => 'Hoboken', 'state_code' => 'NJ',
    ]);
    $source = JobSource::factory()->create(['is_enabled' => true]);
    ExternalJob::factory()->for($source, 'source')->create([
        'title' => 'Manhattan opening', 'zip_code' => '10001', 'city' => 'New York', 'state_code' => 'NY',
    ]);
    JobListing::factory()->published()->create([
        'title' => 'Longmont opening', 'zip_code' => '80501', 'city' => 'Longmont', 'state_code' => 'CO',
    ]);

    Livewire::test(JobBoard::class)
        ->set('location', '07030')->call('search')
        ->assertSee('within 25 miles of 07030')->assertSee('2 jobs found')
        ->assertSee('Manhattan opening')->assertSee('Hoboken opening')
        ->set('radius', '100')->assertDontSee('Longmont opening')
        ->set('radius', 'any')->assertSee('Any distance from 07030')->assertSee('3 jobs found')
        ->assertSee('Longmont opening')->assertSee('Manhattan opening')
        ->set('sort', 'nearest')->assertSet('sort', 'nearest')->assertSeeInOrder(['Hoboken opening', 'Longmont opening'])
        ->set('states', 'CO')->assertSee('1 job found')->assertDontSee('Manhattan opening')
        ->set('states', '')->set('location', 'Longmont, CO')->assertSee('Manhattan opening')
        ->set('location', '07030')->set('radius', '0')->assertSee('1 job found')->assertDontSee('Manhattan opening')
        ->set('location', 'Hoboken, NJ')->set('radius', '5')->assertSee('Manhattan opening')
        ->set('location', '80202')->set('radius', '25')->assertDontSee('Longmont opening')
        ->set('radius', '50')->assertSee('Longmont opening')
        ->set('location', 'Denver')->assertSee('Add a state or ZIP code')
        ->set('location', 'Colorado')->assertSee('Longmont opening')->assertDontSee('within 50 miles')
        ->call('clearFilters')->assertSet('radius', '25')->assertSee('Longmont opening');
});

test('a radius applies to featured jobs and handles ZIPs without coordinates', function () {
    $this->seed(JobBoardSeeder::class);
    $this->artisan('jobs:demo')->assertSuccessful();
    $this->get(route('home', ['location' => '80014']))->assertSee('Summit Motor Group')
        ->assertSee('within 25 miles of 80014')->assertDontSee('Canyon Auto Group');
    $this->get(route('home', ['location' => '80014', 'radius' => '5']))->assertSee('No jobs match');
    $this->get(route('home', ['location' => '80202', 'radius' => '99999']))->assertSee('within 25 miles');
    $zip = ZipCode::whereNull('latitude')->firstOrFail();
    $this->get(route('jobs.index', ['location' => $zip->code, 'radius' => 'any']))
        ->assertOk()->assertSee('Showing jobs at any distance')->assertSee('Summit Motor Group')->assertSee('Canyon Auto Group');
    $this->get(route('home', ['location' => $zip->code]))->assertSee('Showing exact matches only');
});
