<?php

use App\Models\JobListing;
use App\Models\State;
use App\Models\User;
use App\Models\ZipCode;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Dom\HTMLDocument;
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
        $job->employer->publicUrl() => 'Companies',
        route('employers') => 'For employers',
        route('pricing') => 'For employers',
    ] as $url => $section) {
        Livewire::flushState();
        $response = $this->get($url)->assertOk();
        $page = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR);
        expect($page->querySelectorAll('script[data-update-uri]')->length)->toBe(1)
            ->and($page->querySelectorAll('.board-header')->length)->toBe(1);
        $header = $page->querySelector('.board-header');
        expect($header->querySelectorAll('nav[aria-label="Main"] [aria-current]')->length)->toBe(1)
            ->and($header->querySelector('[aria-current]')->textContent)->toBe($section)
            ->and($header->querySelector('[aria-label="Toggle navigation"]'))->not->toBeNull()
            ->and($header->querySelector('.board-button')->getAttribute('href'))->toBe(route('employers'));
        foreach (['companies.index', 'employers', 'login', 'register'] as $route) {
            expect($header->querySelector('a[href="'.route($route).'"]'))->not->toBeNull();
        }
        expect($header->querySelector('.department-menu a[href="'.route('jobs.department', 'sales').'"]'))->not->toBeNull();
    }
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
