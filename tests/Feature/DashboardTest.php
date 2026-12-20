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
