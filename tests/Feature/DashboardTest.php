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

    $this->actingAs($user)->get(route('dashboard'))
        ->assertOk()
        ->assertSeeText($title)
        ->assertSee(route('profile.edit'))
        ->assertSee(route('security.edit'));
})->with([
    ['admin', 'Admin dashboard'],
    ['employer', 'Employer dashboard'],
    ['candidate', 'Candidate dashboard'],
]);
