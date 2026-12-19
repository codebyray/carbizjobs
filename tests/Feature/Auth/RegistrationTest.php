<?php

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Notification;
use Laravel\Fortify\Features;
use Spatie\Permission\Exceptions\RoleDoesNotExist;

beforeEach(function () {
    $this->skipUnlessFortifyHas(Features::registration());

    $this->registration = [
        'name' => 'Alex Rivera',
        'email' => 'alex@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ];
});

test('registration offers only employer and candidate accounts', function () {
    $this->get(route('register'))
        ->assertOk()
        ->assertSee('value="employer"', false)
        ->assertSee('value="candidate"', false)
        ->assertDontSee('value="admin"', false);
});

test('new users receive only their requested public role and must verify their email', function (string $role) {
    $this->seed(RolesAndPermissionsSeeder::class);
    Notification::fake();

    $this->post(route('register.store'), $this->registration + [
        'role' => $role,
        'roles' => ['admin'],
        'email_verified_at' => now()->toDateTimeString(),
    ])->assertSessionHasNoErrors()->assertRedirect(route('dashboard', absolute: false));

    $user = User::sole();
    $this->assertAuthenticatedAs($user);
    expect($user->getRoleNames()->all())->toBe([$role])
        ->and($user->hasVerifiedEmail())->toBeFalse();

    $this->get(route('dashboard'))->assertRedirect(route('verification.notice'));

    $verification = Notification::sent($user, VerifyEmail::class)->sole();
    $this->get($verification->toMail($user)->actionUrl)->assertRedirect();
    expect($user->refresh()->hasVerifiedEmail())->toBeTrue();

    $this->get(route('dashboard'))->assertOk()->assertSeeText(ucfirst($role).' dashboard');
})->with(['employer', 'candidate']);

test('registration rejects non-public or invalid account types', function (array $extra) {
    $this->seed(RolesAndPermissionsSeeder::class);

    $this->post(route('register.store'), $this->registration + $extra)
        ->assertSessionHasErrors('role');

    $this->assertGuest();
    $this->assertDatabaseCount('users', 0);
})->with([
    'missing' => [[]],
    'admin' => [['role' => 'admin']],
    'unknown' => [['role' => 'manager']],
    'multiple roles' => [['role' => ['employer', 'admin']]],
]);

test('registration rolls back the user if roles have not been seeded', function () {
    $this->withoutExceptionHandling();

    expect(fn () => $this->post(route('register.store'), $this->registration + ['role' => 'employer']))
        ->toThrow(RoleDoesNotExist::class);

    $this->assertDatabaseCount('users', 0);
});
