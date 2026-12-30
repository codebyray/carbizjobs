<?php

use App\Enums\UserStatus;
use App\Models\Employer;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Notification::fake();
});

test('public reset receipts are the same for a matching account, a repeated request and an unknown address', function () {
    $user = User::factory()->create(['email' => 'member@example.org']);
    $endpoint = route('password.email');
    $receipt = $this->postJson($endpoint, ['email' => $user->email])->assertOk()->json();
    expect($receipt['message'])->toContain('If an account matches');

    foreach ([$user->email, 'other@example.org'] as $address) {
        $this->postJson($endpoint, ['email' => $address])->assertOk()->assertExactJson($receipt);
        $this->from(route('password.request'))->post($endpoint, ['email' => $address])
            ->assertRedirect(route('password.request'))->assertSessionHasNoErrors()->assertSessionHas('status', $receipt['message']);
    }

    Notification::assertSentToTimes($user, ResetPassword::class, 1);
});

test('account forms have independent limits that expire', function () {
    $email = ['email' => 'guest@example.org'];
    for ($i = 0; $i < 5; $i++) {
        $this->postJson(route('password.email'), $email)->assertOk();
        $this->postJson(route('register.store'), [])->assertUnprocessable();
    }
    $this->postJson(route('password.email'), $email)->assertTooManyRequests()->assertHeader('Retry-After');
    $this->postJson(route('register.store'), [])->assertTooManyRequests();
    $this->postJson(route('password.update'), [])->assertUnprocessable();
    $this->travelWithRedisCache(61);
    $this->postJson(route('password.email'), $email)->assertOk();
});

test('account and staff pages keep personal responses private while public discovery remains available', function () {
    $this->get(route('home'))->assertOk()->assertHeaderMissing('X-Robots-Tag');
    $this->get(route('password.request'))->assertOk()->assertHeader('Cache-Control', 'no-store, private')
        ->assertHeader('X-Frame-Options', 'SAMEORIGIN')->assertHeader('X-Content-Type-Options', 'nosniff');
    $member = User::factory()->create()->assignRole('candidate');
    $profile = $this->actingAs($member)->get(route('profile.edit'))->assertOk()
        ->assertHeader('Referrer-Policy', 'no-referrer');
    $home = $this->get(route('home'))->assertOk()->assertHeaderMissing('X-Robots-Tag');
    foreach ([$profile, $home] as $page) {
        expect($page->headers->get('Cache-Control'))->toContain('no-store', 'private');
    }
    $url = route('admin.users.show', $member);
    $this->get($url)->assertForbidden();
    $staff = User::factory()->create()->givePermissionTo('admin.access');
    $this->actingAs($staff)->get($url)->assertForbidden();
    $staff->givePermissionTo('users.view');
    $this->get($url)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
        ->assertHeader('Referrer-Policy', 'no-referrer')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    expect(config('filesystems.disks.local.serve'))->toBeFalse();
});

test('email and password changes retire outstanding reset links', function () {
    $user = User::factory()->create();
    $email = $user->email;
    Password::createToken($user);
    $user->update(['email' => 'changed@example.org']);
    $this->assertDatabaseMissing('password_reset_tokens', ['email' => $email]);

    Password::createToken($user);
    $user->update(['password' => 'new test password']);
    $this->assertDatabaseMissing('password_reset_tokens', ['email' => $user->email]);
});

test('account deletion clears reset links and owned uploads including archived company images', function () {
    $owner = User::factory()->create()->assignRole('employer');
    Password::createToken($owner);
    $disk = Storage::disk('public');
    $logo = 'company-logos/logo.png';
    $cover = 'company-covers/cover.jpg';
    $other = 'company-logos/other.png';
    foreach ([$logo, $cover, $other] as $path) {
        $disk->put($path, 'image');
    }
    Employer::factory()->for($owner)->create(['logo_path' => $logo]);
    Employer::factory()->for($owner)->create(['cover_path' => $cover])->delete();
    Employer::factory()->create(['logo_path' => $other]);

    $this->actingAs($owner);
    Livewire::test('pages::settings.delete-user-modal')
        ->set('password', 'password')->call('deleteUser')->assertHasNoErrors();
    $this->assertDatabaseMissing('password_reset_tokens', ['email' => $owner->email]);
    $disk->assertMissing([$logo, $cover])->assertExists($other);
});

test('the last active verified administrator must hand off access before leaving', function () {
    $admin = User::factory()->create()->assignRole('admin');
    $replacement = User::factory()->unverified()->create()->assignRole('admin');
    User::factory()->create(['status' => UserStatus::Suspended])->assignRole('admin');
    $this->actingAs($admin);

    Livewire::test('pages::settings.delete-user-modal')
        ->set('password', 'password')->call('deleteUser')->assertHasErrors('password');
    $this->assertAuthenticatedAs($admin);
    $replacement->markEmailAsVerified();
    Livewire::test('pages::settings.delete-user-modal')
        ->set('password', 'password')->call('deleteUser')->assertHasNoErrors();
    $this->assertModelMissing($admin);
    $this->assertModelExists($replacement);
});

test('scheduled reset cleanup keeps unexpired links', function () {
    $older = User::factory()->create();
    $current = User::factory()->create();
    Password::createToken($older);
    $this->travel(61)->minutes();
    $token = Password::createToken($current);

    $this->artisan('auth:clear-resets')->assertSuccessful();
    $this->assertDatabaseMissing('password_reset_tokens', ['email' => $older->email]);
    expect(Password::tokenExists($current, $token))->toBeTrue();
});
