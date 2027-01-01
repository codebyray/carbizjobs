<?php

use App\Models\ExternalJob;
use App\Models\JobCategory;
use App\Models\JobListing;
use App\Models\JobSource;
use App\Models\State;
use App\Models\User;
use App\Models\ZipCode;
use App\Support\JobReferenceData;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Dom\HTMLDocument;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

test('public pages share the board navigation and highlight the current section', function () {
    $this->seed(JobTaxonomySeeder::class);
    State::insert(['name' => 'California', 'code' => 'CA']);
    ZipCode::insert(['code' => '92555', 'state_code' => 'CA', 'city' => 'Moreno Valley', 'aliases' => '[]']);
    $job = JobListing::factory()->published()->create();

    foreach ([
        route('home') => 'Find jobs',
        route('jobs.index') => 'Find jobs',
        route('jobs.department', 'sales') => 'Find jobs',
        route('jobs.place', 'california') => 'Find jobs',
        route('jobs.category', 'automotive-technician') => 'Find jobs',
        $job->publicUrl() => 'Find jobs',
        route('jobs.report', ['direct', $job]) => 'Find jobs',
        route('companies.index') => 'Companies',
        route('events.index') => 'Events',
        $job->employer->publicUrl() => 'Companies',
        route('for-candidates') => 'For Candidates',
        route('employers') => 'For Employers',
        route('pricing') => 'For Employers',
    ] as $url => $section) {
        Livewire::flushState();
        $response = $this->get($url)->assertOk();
        $page = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR);
        expect($page->querySelectorAll('script[data-update-uri]')->length)->toBe(1)
            ->and($page->querySelectorAll('.board-header')->length)->toBe(1);
        $header = $page->querySelector('.board-header');
        expect($header->querySelectorAll('nav[aria-label="Main"] [aria-current]')->length)->toBe(1)
            ->and(trim($header->querySelector('[aria-current]')->textContent))->toBe($section)
            ->and($header->querySelector('[aria-label="Toggle navigation"]'))->not->toBeNull()
            ->and($header->querySelector('.board-button')->getAttribute('href'))->toBe(route('employers'));
        $role = match ($section) {
            'For Employers' => ['role' => 'employer'],
            'For Candidates' => ['role' => 'candidate'],
            default => [],
        };
        expect($header->querySelector('a[href="'.route('register', $role).'"]'))->not->toBeNull();
        foreach (['companies.index', 'employers', 'login'] as $route) {
            expect($header->querySelector('a[href="'.route($route).'"]'))->not->toBeNull();
        }
        expect($header->querySelector('.department-menu a[href="'.route('jobs.department', 'sales').'"]'))->not->toBeNull();
    }
});

test('department badges count visible openings across sources independently of the current search', function () {
    $this->seed(JobTaxonomySeeder::class);
    State::insert(['name' => 'California', 'code' => 'CA']);
    ZipCode::insert(['code' => '92555', 'state_code' => 'CA', 'city' => 'Moreno Valley', 'aliases' => '[]']);
    $job = JobListing::factory()->published()->create();
    JobListing::factory()->create();
    JobListing::factory()->published()->create(['published_at' => now()->subDays(35)]);
    $source = JobSource::factory()->create(['is_enabled' => true]);
    $partner = ExternalJob::factory()->for($source, 'source');
    $partner->create(['deduplication_key' => $job->deduplication_key]);
    $partner->create(['hidden_at' => now()]);
    $partner->create();
    $partner->create(['job_category_id' => JobCategory::whereSlug('sales-management')->sole()->id]);

    foreach ([route('jobs.index'), route('jobs.category', 'sales-management'), route('companies.index')] as $url) {
        Livewire::flushState();
        $page = HTMLDocument::createFromString($this->get($url)->assertOk()->getContent(), LIBXML_NOERROR);
        $menu = $page->querySelector('.department-menu');
        expect($menu->querySelector('a[href$="/sales"] .department-count')->textContent)->toBe('1 job')
            ->and($menu->querySelector('a[href$="/technicians"] .department-count')->textContent)->toBe('2 jobs')
            ->and($menu->querySelector('a.is-empty[href$="/parts"] .department-count')->textContent)->toBe('0 jobs')
            ->and($menu->querySelector('.department-all')->getAttribute('href'))->toBe(route('jobs.index'))
            ->and($menu->querySelector('.department-all .department-count')->textContent)->toBe('3');
    }

    DB::enableQueryLog();
    expect(JobReferenceData::navigationCounts()['total'])->toBe(3);
    expect(DB::getQueryLog())->toBeEmpty();
    DB::disableQueryLog();

    $source->forceFill(['is_enabled' => false])->save();
    $this->travelWithRedisCache(61);
    expect(JobReferenceData::navigationCounts()['total'])->toBe(1);
});

test('the same account and posting shortcuts appear on employer and company pages', function (string $role) {
    $this->seed(RolesAndPermissionsSeeder::class);
    $user = User::factory()->create()->assignRole($role);
    $this->actingAs($user);
    foreach (['companies.index', 'employers'] as $route) {
        $page = HTMLDocument::createFromString($this->get(route($route))->assertOk()->getContent(), LIBXML_NOERROR);
        $actions = $page->querySelector('.board-header .board-actions');
        expect($actions->querySelector('a')->getAttribute('href'))->toBe(route($user->dashboardRoute()))
            ->and($actions->querySelector('.board-button')->getAttribute('href'))
            ->toBe(route($role === 'employer' ? 'employer.listings.create' : 'employers'));
    }
})->with(['candidate', 'employer', 'admin']);
