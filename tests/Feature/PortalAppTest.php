<?php

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;

test('only verified candidates and employers are offered installation on the app host', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    foreach (['candidate', 'employer'] as $role) {
        $this->actingAs(User::factory()->create()->assignRole($role))->get(route('dashboard'))
            ->assertOk()->assertSee('rel="manifest" href="/manifest.webmanifest"', false)
            ->assertSee('/images/portal-180.png')->assertSee('data-install-open')
            ->assertSee('data-check-update')->assertSee('data-update-notice')->assertSee('data-connection-notice')
            ->assertSee('data-worker="/portal-worker.js"', false)->assertSee('Install app');
        $this->get(route('home'))->assertOk()->assertDontSee('rel="manifest"', false)->assertDontSee('data-install-open')
            ->assertDontSee('data-connection-notice')->assertDontSee('data-check-update');
    }

    $this->actingAs(User::factory()->unverified()->create()->assignRole('candidate'))
        ->get(route('profile.edit'))->assertOk()->assertDontSee('data-install-open')
        ->assertDontSee('data-connection-notice')->assertDontSee('data-check-update');
    $this->actingAs(User::factory()->create()->assignRole('admin'))->get(route('admin.dashboard'))
        ->assertOk()->assertDontSee('rel="manifest"', false)->assertDontSee('data-install-open')
        ->assertDontSee('data-connection-notice')->assertDontSee('data-check-update');
    $this->get(route('profile.edit'))->assertOk()->assertDontSee('data-install-open')
        ->assertDontSee('data-connection-notice')->assertDontSee('data-check-update');
});

test('the public app manifest starts at an authenticated role dashboard with real branded icons', function () {
    $manifest = $this->get(route('portal.manifest'))->assertOk()
        ->assertHeader('Content-Type', 'application/manifest+json; charset=utf-8')
        ->assertCookieMissing(config('session.cookie'))
        ->assertJsonPath('name', 'Car Business Jobs')->assertJsonPath('scope', '/')
        ->assertJsonPath('display', 'standalone')->assertJsonPath('id', '/dashboard')
        ->assertJsonPath('start_url', '/dashboard')->json();

    $this->get('https://app.carbizjobs.test'.$manifest['start_url'])->assertRedirect(route('login'));
    expect(array_column($manifest['icons'], 'sizes'))->toContain('192x192', '512x512')
        ->and(array_column($manifest['icons'], 'purpose'))->toContain('maskable');
    foreach ([...$manifest['icons'], ['src' => '/images/portal-180.png', 'sizes' => '180x180']] as $icon) {
        $image = getimagesize(public_path($icon['src']));
        expect($image['mime'])->toBe('image/png')
            ->and($image[0].'x'.$image[1])->toBe($icon['sizes']);
    }
});

test('the worker is session independent and only the dedicated app host serves install resources', function () {
    $this->get(route('portal.worker'))->assertOk()->assertHeader('Content-Type', 'text/javascript; charset=utf-8')
        ->assertCookieMissing(config('session.cookie'))->assertSee('You’re offline', false)
        ->assertSee('// Portal build ', false)->assertSee('activate-update')
        ->assertDontSee('caches.open')->assertDontSee('csrf-token');

    foreach (['/manifest.webmanifest', '/portal-worker.js'] as $path) {
        foreach (['https://carbizjobs.test', 'https://admin.carbizjobs.test'] as $origin) {
            $this->get($origin.$path)->assertNotFound();
        }
    }

    config(['fortify.domain' => null]);
    $this->get(route('portal.worker'))->assertNotFound();
    $this->get(route('portal.manifest'))->assertNotFound();
});
