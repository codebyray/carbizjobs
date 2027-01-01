<?php

use App\Enums\UserStatus;
use App\Models\LoginActivity;
use App\Models\User;
use App\Notifications\ConfirmAccountAccess;
use App\Services\AccountSecurity;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\SocialProviderStub;

beforeEach(function () {
    Notification::fake();
    $this->seed(RolesAndPermissionsSeeder::class);
    SocialProviderStub::configure();
    $this->user = User::factory()->create(['password' => null])->assignRole('candidate');
    $this->link = fn ($provider) => $this->user->connectedAccounts()->forceCreate([
        'provider' => $provider, 'subject_hash' => hash('sha256', 'sample'),
    ]);
    $this->google = ($this->link)('google');
    $this->send = function () {
        $this->withCookie(config('session.cookie'), session()->getId())->post(route('security.code.send'))->assertRedirect(route('password.confirm'));

        return Notification::sent($this->user, ConfirmAccountAccess::class)->last()->code;
    };
    $this->verify = function ($code) {
        $cookie = config('session.cookie');
        $response = $this->withCookie($cookie, session()->getId())->post(route('security.code.verify'), ['confirmation_code' => $code]);
        $this->withCookie($cookie, session()->getId());

        return $response;
    };
    $this->confirm = function () {
        $this->actingAs($this->user);
        ($this->verify)(($this->send)())->assertSessionHasNoErrors()->assertSessionHas('auth.password_confirmed_at');
    };
    $this->password = ['password' => 'NewPassword123!', 'password_confirmation' => 'NewPassword123!'];
});

test('a signed-in member uses a single-use code in place of a password confirmation', function () {
    $this->actingAs($this->user)->get(route('security.sessions'))->assertRedirect(route('password.confirm'));
    $this->get(route('password.confirm'))->assertOk()->assertSee('Email me a code')->assertDontSee('current-password');
    $first = ($this->send)();
    $code = ($this->send)();
    $message = Notification::sent($this->user, ConfirmAccountAccess::class)->last();
    expect((string) $message->toMail($this->user)->render())->toContain($code)
        ->and(json_encode(session()->all()))->not->toContain($code);
    ($this->verify)($first)->assertSessionHasErrors('confirmation_code')->assertSessionMissing('auth.password_confirmed_at');
    ($this->verify)($code)->assertRedirect(route('security.sessions'));
    $this->get(route('security.sessions'))->assertOk();
    ($this->verify)($code)->assertSessionHasErrors('confirmation_code');
    $this->travel(11)->minutes();
    $this->get(route('security.sessions'))->assertRedirect(route('password.confirm'));
    expect(AccountSecurity::emailConfirmed($this->user))->toBeFalse();
});

test('codes cannot be reused from a different session or after expiry or five failed attempts', function ($change) {
    $this->actingAs($this->user);
    $code = ($this->send)();
    if ($change === 'session') {
        session()->regenerate(true);
    } elseif ($change === 'expiry') {
        $this->travel(11)->minutes();
    } elseif ($change === 'version') {
        $this->user->increment('moderation_version');
    } else {
        for ($i = 0; $i < 5; $i++) {
            ($this->verify)('00000000')->assertSessionHasErrors('confirmation_code');
        }
    }

    ($this->verify)($code)->assertSessionHasErrors('confirmation_code')->assertSessionMissing('auth.password_confirmed_at');
})->with(['session', 'expiry', 'version', 'attempts']);

test('confirmation is rate limited and unavailable to guests, password users, staff and suspended accounts', function () {
    $send = route('security.code.send');
    $this->post($send)->assertRedirect(route('login'));
    foreach ([User::factory()->create()->assignRole('candidate'), User::factory()->create(['password' => null])->assignRole(['candidate', 'admin']),
        User::factory()->create(['password' => null, 'status' => UserStatus::Suspended])->assignRole('employer')] as $other) {
        $this->actingAs($other)->post($send)->assertForbidden();
        ($this->verify)('00000000')->assertForbidden();
    }
    Notification::assertNothingSent();
    $this->actingAs($this->user);
    for ($i = 0; $i < 3; $i++) {
        ($this->send)();
    }
    $this->post($send)->assertTooManyRequests();
});

test('the only usable provider is protected in the UI and on direct disconnect requests', function () {
    ($this->confirm)();
    $other = ($this->link)('linkedin');
    $remove = route('security.connections.destroy', $this->google);
    config(['services.linkedin-openid.enabled' => false]);
    $this->get(route('security.connections.index'))->assertSee('Only sign-in method')->assertDontSee('Disconnect Google');
    $this->delete($remove)->assertSessionHasErrors('connection');
    config(['services.linkedin-openid.enabled' => true]);
    $this->delete($remove)->assertSessionHasNoErrors();
    $this->delete(route('security.connections.destroy', $other))->assertSessionHasErrors('connection');
    expect($this->user->connectedAccounts()->sole()->is($other))->toBeTrue();
});

test('a first password requires a fresh confirmation and allows removal of the last provider', function () {
    $this->actingAs($this->user);
    $save = fn () => Livewire::test('pages::settings.security')->set($this->password)->call('updatePassword');
    $save()->assertForbidden();
    expect($this->user->fresh()->hasPassword())->toBeFalse();
    ($this->confirm)();
    $this->get(route('security.edit'))->assertSee('Add a backup password')->assertDontSee('Current password');
    $save()->assertHasNoErrors();
    $this->user->refresh();
    expect(Hash::check($this->password['password'], $this->user->password))->toBeTrue()
        ->and($this->user->notifications()->where('topic', 'security')->count())->toBe(1);
    $this->get(route('password.confirm'))->assertSee('Confirm password')->assertDontSee('Email me a code');
    $this->post(route('password.confirm.store'), $this->password)->assertSessionHasNoErrors()->assertSessionHas('auth.password_confirmed_at');
    $this->delete(route('security.connections.destroy', $this->google))
        ->assertSessionHasNoErrors()->assertRedirect(route('security.connections.index'));
    expect($this->user->connectedAccounts()->exists())->toBeFalse();
});

test('email changes and deletion cannot bypass recent confirmation on social-only accounts', function () {
    $this->actingAs($this->user);
    $email = $this->user->email;
    Livewire::test('pages::settings.profile')->set('email', 'other@example.org')->call('updateProfileInformation')
        ->assertRedirect(route('password.confirm'));
    expect($this->user->fresh()->email)->toBe($email);
    $delete = fn ($text) => Livewire::test('pages::settings.delete-user-modal')->set('password', $text)->call('deleteUser');
    $delete('DELETE')->assertForbidden();
    ($this->confirm)();
    $delete('wrong')->assertHasErrors('password');
    $delete('DELETE')->assertRedirect('/');
    expect($this->user->fresh())->toBeNull();
});

test('lost provider recovery uses the password broker, ends sessions and preserves the second factor', function ($disconnect) {
    $user = $this->user;
    $user->forceFill(['two_factor_secret' => encrypt('secret'), 'two_factor_confirmed_at' => now(),
        'two_factor_recovery_codes' => encrypt(json_encode(['recovery-code-1']))])->save();
    AccountSecurity::start($user, 'google');
    $this->flushSession();
    config(['services.google.enabled' => false]);
    $address = ['email' => $user->email];
    $known = $this->postJson(route('password.email'), $address)->assertOk()->json();
    $this->postJson(route('password.email'), ['email' => 'unknown@example.org'])->assertExactJson($known);
    $notification = Notification::sent($user, ResetPassword::class)->sole();
    expect((string) $notification->toMail($user)->render())->toContain('Recover your account');
    $input = $address + $this->password + ['token' => $notification->token, 'disconnect_providers' => $disconnect];
    $this->post(route('password.update'), ['token' => 'wrong'] + $input)->assertSessionHasErrors('email');
    expect($user->fresh()->password)->toBeNull()->and($user->connectedAccounts()->count())->toBe(1);
    $this->post(route('password.update'), $input)->assertSessionHasNoErrors()->assertRedirect(route('login', absolute: false));
    $this->assertGuest();
    $this->post(route('password.update'), $input)->assertSessionHasErrors('email');
    expect($user->fresh()->hasPassword())->toBeTrue()
        ->and($user->connectedAccounts()->count())->toBe($disconnect ? 0 : 1)
        ->and(LoginActivity::activeFor($user)->count())->toBe(0);
    $this->post(route('login.store'), $address + $this->password)->assertRedirect(route('two-factor.login'));
    $this->assertGuest();
})->with([true, false]);
