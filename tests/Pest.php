<?php

use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Vite;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->beforeEach(function () {
        if (config('app.portal_domain')) {
            throw new RuntimeException('Use composer test:browser to serve the portal on the browser test host.');
        }

        // Always exercise the compiled assets, even with a local Vite server running.
        app(Vite::class)->useHotFile(storage_path('framework/browser.hot'));
        Http::preventStrayRequests();
        $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    })
    ->in('Browser');

pest()->browser()->timeout(8000);
