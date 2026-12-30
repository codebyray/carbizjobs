<?php

use App\Models\JobListing;
use App\Models\User;
use App\Services\LaunchReadiness;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\LocationSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    $this->admin = User::factory()->create()->assignRole('admin');
    $this->url = route('admin.launch');
});

test('readiness is private and requires verified administration, settings and reporting permissions', function () {
    $this->get($this->url)->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create()->assignRole('candidate'))->get($this->url)->assertForbidden();
    $this->actingAs(User::factory()->unverified()->create()->assignRole('admin'))->get($this->url)->assertRedirect();
    $this->actingAs($this->admin)->get(route('admin.analytics.health'))->assertOk()->assertSee($this->url);
    $role = $this->admin->roles()->first();
    foreach (['reports.view', 'settings.manage'] as $permission) {
        $role->revokePermissionTo($permission);
        $this->actingAs($this->admin->fresh())->get($this->url)->assertForbidden();
        $this->get(route('admin.dashboard'))->assertDontSee($this->url);
        $role->givePermissionTo($permission);
    }
});

test('CLI and dashboard share read-only results with no secrets or customer data', function () {
    Queue::fake();
    Http::fake();
    config(['promotions.stripe_secret' => 'sk_test_do_not_display', 'mail.password' => 'hidden_password',
        'queue.connections.redis.retry_after' => 60, 'mail.default' => 'smtp', 'mail.mailers.smtp.url' => 'smtp://127.0.0.1:1025',
        'mail.from.address' => 'team@carbizjobs.com']);
    $opening = JobListing::factory()->remote()->published()->create(['description' => 'Unique applicant instructions']);
    $this->actingAs($this->admin)->get($this->url)->assertOk()
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')->assertSee('Launch blockers')->assertSee('Soft launch controls')->assertSee('Renewal review')
        ->assertSee('Platform health')->assertSee('JobPosting data')->assertSee('Before opening registration')
        ->assertDontSee('sk_test_do_not_display')->assertDontSee('hidden_password')->assertDontSee($opening->description);
    expect(Artisan::call('jobs:launch-check --json'))->toBe(1);
    $output = Artisan::output();
    expect($output)->not->toContain('hidden_password', 'sk_test_do_not_display', $opening->description);
    $report = json_decode($output, true, flags: JSON_THROW_ON_ERROR);
    expect($report)->toEqual(app(LaunchReadiness::class)->report())
        ->and($report['ready'])->toBeFalse()
        ->and($report['counts']['blocked'])->toBeGreaterThan(0);
    foreach (['environment', 'queues', 'mail', 'payments'] as $id) {
        expect($report['checks'][$id]['status'])->toBe('blocked');
    }
    foreach (['admin', 'schema', 'demo'] as $id) {
        expect($report['checks'][$id]['status'])->toBe('passed');
    }
    expect($opening->views()->count())->toBe(0);
    Http::assertNothingSent();
    Queue::assertNothingPushed();
});

test('a free launch needs no Stripe keys and cannot silently leave subscriptions enabled', function () {
    config(['promotions.stripe_secret' => '', 'promotions.webhook_secret' => '', 'promotions.allow_live' => false,
        'promotions.subscriptions' => false]);
    $status = fn () => app(LaunchReadiness::class)->report()['checks']['payments']['status'];
    expect($status())->toBe('passed');
    config(['promotions.subscriptions' => true]);
    expect($status())->toBe('blocked');
    config(['promotions.subscriptions' => false, 'promotions.stripe_secret' => 'sk_live_hidden']);
    expect($status())->toBe('blocked');
});

test('a partial frontend build and a hot marker fail the production check', function () {
    $disk = Storage::fake('release');
    $this->app->usePublicPath($disk->path(''));
    $status = fn () => app(LaunchReadiness::class)->report()['checks']['assets']['status'];
    $manifest = [];
    foreach (['css/app.css', 'css/job-board.css', 'js/app.js', 'js/job-board.js'] as $file) {
        $manifest['resources/'.$file] = ['file' => $file, 'isEntry' => true];
        $disk->put('build/'.$file, 'content');
    }
    $disk->put('build/manifest.json', json_encode($manifest));
    expect($status())->toBe('passed');
    $disk->put('hot', 'local');
    expect($status())->toBe('blocked');
    $disk->delete(['hot', 'build/js/app.js']);
    expect($status())->toBe('blocked');
    $disk->put('build/manifest.json', 'malformed');
    expect($status())->toBe('blocked');
});

test('a dated policy needs explicit approval before its effective day and search publication', function () {
    $this->travelTo('2027-02-28 09:00:00 UTC');
    $url = route('info.privacy');
    foreach ([[true, '2027-02-01'], [false, null], [false, '2027-02-30'], [false, '2027-03-01']] as [$draft, $date]) {
        config(['information.privacy.draft' => $draft, 'information.privacy.effective_on' => $date]);
        $this->get($url)->assertSee('Draft for review')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get(route('sitemap'))->assertDontSee($url);
        expect(app(LaunchReadiness::class)->report()['checks']['policy.privacy']['status'])->toBe('blocked');
    }
    $this->travel(1)->day();
    $this->get($url)->assertOk()->assertDontSee('Draft for review')->assertSee('March 1, 2027')->assertHeaderMissing('X-Robots-Tag');
    $this->get(route('sitemap'))->assertSee($url);
    expect(app(LaunchReadiness::class)->report()['checks']['policy.privacy']['status'])->toBe('passed');
});

test('unresolved remote eligibility is flagged and never advertised as nationwide', function () {
    $job = JobListing::factory()->remote()->published()->create(['description' => 'Repair vehicles.']);
    // Simulate a missing reference after publication, bypassing the model's write-time validation.
    $job->forceFill(['eligible_states' => ['CA']])->saveQuietly();
    $this->get($job->publicUrl())->assertOk()->assertDontSee('JobPosting');
    expect(app(LaunchReadiness::class)->report()['checks']['schema']['status'])->toBe('review');
});

test('a configured free board can pass preflight while manual content review remains', function () {
    $this->seed(LocationSeeder::class);
    $this->app->instance('config_loaded_from_cache', true);
    $this->app->instance('routes.cached', true);
    $this->app->detectEnvironment(fn () => 'production');
    $disk = Storage::fake('release');
    $disk->makeDirectory('site/storage');
    $disk->makeDirectory('private');
    $this->app->usePublicPath($disk->path('site'));
    $manifest = [];
    foreach (['css/app.css', 'css/job-board.css', 'js/app.js', 'js/job-board.js'] as $file) {
        $manifest['resources/'.$file] = ['file' => $file, 'isEntry' => true];
        $disk->put('site/build/'.$file, 'content');
    }
    $disk->put('site/build/manifest.json', json_encode($manifest));
    config(['filesystems.disks.public.root' => $disk->path('site/storage'), 'filesystems.disks.local.root' => $disk->path('private'),
        'app.debug' => false, 'app.url' => 'https://carbizjobs.com', 'app.portal_domain' => 'carbizjobs.com',
        'horizon.domain' => 'admin.carbizjobs.com', 'fortify.domain' => 'app.carbizjobs.com',
        'session.secure' => true, 'session.domain' => 'carbizjobs.com',
        'mail.default' => 'smtp', 'mail.mailers.smtp.host' => 'smtp.carbizjobs.com', 'mail.mailers.smtp.url' => null,
        'mail.from.address' => 'team@carbizjobs.com', 'promotions.stripe_secret' => null, 'promotions.webhook_secret' => null,
        'promotions.allow_live' => false, 'promotions.subscriptions' => false]);
    foreach (['home' => '', 'login' => 'app.', 'admin.dashboard' => 'admin.'] as $route => $prefix) {
        Route::getRoutes()->getByName($route)->domain($prefix.'carbizjobs.com');
    }
    foreach (['privacy', 'terms', 'posting-guidelines', 'refund-policy'] as $slug) {
        config(["information.$slug.draft" => false, "information.$slug.effective_on" => '2026-01-01']);
    }
    $this->artisan('jobs:launch-check')->expectsOutputToContain('[REVIEW] Direct openings')->assertSuccessful();
    config(['session.secure' => false]);
    $this->artisan('jobs:launch-check')->expectsOutputToContain('[CHECK] Secure HTTP-only')->assertFailed();
});

test('a preview suppresses public indexing and structured data without hiding the actual job', function () {
    config(['app.public_indexing' => false]);
    $job = JobListing::factory()->remote()->published()->create(['description' => 'Repair vehicles.']);
    $this->get(route('robots'))->assertSee('Disallow: /')->assertDontSee('Sitemap:');
    $this->get(route('sitemap'))->assertNotFound();
    $this->get(route('sitemap.jobs', 1))->assertNotFound();
    $this->get(route('home'))->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    $this->get($job->publicUrl())->assertOk()->assertSee('Repair vehicles.')->assertDontSee('JobPosting')
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    expect(app(LaunchReadiness::class)->report()['checks']['indexing']['status'])->toBe('review');
});
