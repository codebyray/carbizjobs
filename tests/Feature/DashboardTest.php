<?php

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;

test('guests are redirected to the login page', function () {
    $this->get(route('dashboard'))->assertRedirect(route('login'));
});

test('an account without dashboard permissions is denied', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('dashboard'))
        ->assertForbidden();
});

test('verified accounts see the dashboard for their permissions', function (string $role, string $title) {
    $this->seed(RolesAndPermissionsSeeder::class);
    $user = User::factory()->create()->assignRole($role);

    $this->actingAs($user)->get(route($role === 'admin' ? 'admin.dashboard' : 'dashboard'))
        ->assertOk()
        ->assertSeeText($title)
        ->assertSeeInOrder(["localStorage.setItem('flux.appearance', 'light')", 'window.Flux.applyAppearance('], false)
        ->assertDontSee('<html lang="en" class="dark">', false)
        ->assertSee('data-test="portal-page">Dashboard</span>', false)
        ->assertSee(route('profile.edit'))
        ->assertSee(route('security.edit'))
        ->assertSee(route('appearance.edit'))
        ->assertSeeText('My profile')->assertSeeText('Account security')
        ->assertSeeText($role === 'admin' ? 'Internal' : ucfirst($role))
        ->assertSeeInOrder(['data-test="portal-topbar"', 'data-test="appearance-menu-button"', 'data-test="user-menu-button"', 'data-test="logout-button"'], false)
        ->assertDontSee('sidebar-menu-button');
})->with([
    ['admin', 'Admin dashboard'],
    ['employer', 'Employer dashboard'],
    ['candidate', 'Candidate dashboard'],
]);

test('the public board, accounts and admin area use the correct hosts', function () {
    expect(route('home'))->toBe('https://carbizjobs.test')
        ->and(route('login'))->toBe('https://app.carbizjobs.test/login')
        ->and(route('admin.dashboard'))->toBe('https://admin.carbizjobs.test')
        ->and(config('session.domain'))->toBe('carbizjobs.test');

    $this->get('https://carbizjobs.test/register?role=employer')
        ->assertRedirect(route('register', ['role' => 'employer']));
    $this->get('https://app.carbizjobs.test')->assertRedirect(route('dashboard'));
    $this->get(route('admin.dashboard'))->assertRedirect(route('login'));
    $this->get('https://admin.carbizjobs.test/register')->assertNotFound();
    $this->get('https://app.carbizjobs.test/jobs')->assertNotFound();

    $this->seed(RolesAndPermissionsSeeder::class);
    foreach (['employer', 'candidate'] as $role) {
        $this->actingAs(User::factory()->create()->assignRole($role))
            ->get(route('admin.dashboard'))->assertForbidden();
    }

    $this->actingAs(User::factory()->create()->assignRole('admin'))
        ->get(route('dashboard'))->assertRedirect(route('admin.dashboard'));
});

test('the portal header names the active page across account roles', function (string $role, string $route, string $page) {
    $this->seed(RolesAndPermissionsSeeder::class);
    $user = User::factory()->create()->assignRole($role);
    $this->actingAs($user)->get(route($route))->assertOk()
        ->assertSee('data-test="portal-page">'.$page.'</span>', false)
        ->assertDontSee('Car Business Jobs Administration');
})->with([
    ['admin', 'admin.companies.index', 'Companies'],
    ['candidate', 'candidate.saved', 'Saved jobs'],
    ['employer', 'employer.orders.index', 'Upgrade orders'],
    ['employer', 'profile.edit', 'Profile settings'],
]);

test('candidate dashboard searches the public board with the usual radius', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->actingAs(User::factory()->create()->assignRole('candidate'))
        ->get(route('dashboard'))->assertOk()
        ->assertSeeInOrder(['action="'.route('jobs.index').'"', 'name="q"', 'name="location"', 'name="radius"', 'value="25" selected'], false);
});
