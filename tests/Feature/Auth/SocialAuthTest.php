<?php

use App\Enums\UserStatus;
use App\Models\ConnectedAccount;
use App\Models\EarlyAccessInvitation;
use App\Models\LoginActivity;
use App\Models\PlatformSetting;
use App\Models\ReferralLink;
use App\Models\User;
use App\Services\AccountSecurity;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Notification;
use Tests\SocialProviderStub;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Notification::fake();
    $this->http = SocialProviderStub::configure();
    $this->start = function ($provider = 'google', $intent = 'login', $input = []) {
        $response = $this->post(route('social.start', [$provider, $intent]), $input)->assertRedirect();
        parse_str(parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);
        expect($query['redirect_uri'])->toBe(route('social.callback', $provider));

        return $query['redirect_uri'].'?state='.$query['state'].'&code=private-code';
    };
    $this->signup = function ($provider = 'google', $role = 'candidate', $email = 'alex@example.org') {
        SocialProviderStub::profile($this->http, 'Subject-AA', $email);
        $url = ($this->start)($provider, 'register', ['role' => $role]);
        $review = $this->get($url)->assertSessionHasNoErrors()->assertRedirect()->headers->get('Location');
        $this->assertGuest();
        expect(json_encode(session()->all()))->not->toContain('private-code', 'access-test-only', 'Subject-AA', 'alex@example.org');
        $this->get($review)->assertOk()->assertSee('Finish signing up')->assertSee('Alex Taylor')
            ->assertSee('social_nonce')->assertDontSee('Subject-AA')->assertDontSee('access-test-only');

        return [
            'role' => $role, 'email' => $email ?? 'alex@example.org', 'name' => 'Alex',
            'password' => 'password', 'password_confirmation' => 'password',
            'social_nonce' => session('social.signup.nonce'),
        ];
    };
    $this->linked = function (User $user) {
        return $user->connectedAccounts()->forceCreate(['provider' => 'google', 'subject_hash' => hash('sha256', 'Subject-AA')]);
    };
    $this->settings = function ($options) {
        $settings = PlatformSetting::findOrFail(1);
        $settings->options = $options + $settings->options;
        $settings->save();
        request()->attributes->remove(PlatformSetting::class);
    };
});

test('staff-only providers require an enrolled identity and a second factor and cannot register members', function ($provider) {
    $admin = User::factory()->withTwoFactor()->create(['staff_two_factor_required' => true])->assignRole('admin');
    $admin->connectedAccounts()->forceCreate(['provider' => $provider, 'subject_hash' => hash('sha256', 'Subject-AA'), 'staff' => true]);
    ($this->settings)(['social_'.$provider => 'paused', 'staff_social_'.$provider => 'login']);
    $this->get(route('login'))->assertSee(route('social.start', [$provider, 'login']))->assertSee('staff only');
    $this->post(route('social.start', [$provider, 'register']), ['role' => 'admin'])->assertNotFound();
    SocialProviderStub::profile($this->http);
    $this->get(($this->start)($provider))->assertRedirect(route('two-factor.login'));
    $this->assertGuest();
    $this->post(route('two-factor.login.store'), ['recovery_code' => 'recovery-code-1'])
        ->assertSessionHas('security_verified', $admin->id);
    $this->assertAuthenticatedAs($admin);
    $this->get(route('admin.dashboard'))->assertOk();
    $this->assertDatabaseHas('social_provider_days', ['provider' => $provider, 'sign_ins' => 1, 'registrations' => 0]);
})->with(['google', 'facebook', 'linkedin']);

test('staff identities fail closed without eligibility or explicit staff enrollment', function ($change) {
    $admin = User::factory()->withTwoFactor()->create()->assignRole(['admin', 'candidate']);
    $link = ($this->linked)($admin);
    if ($change !== 'member link') {
        $link->forceFill(['staff' => true])->save();
    }
    if ($change !== 'default') {
        ($this->settings)(['staff_social_google' => 'enabled']);
    }
    match ($change) {
        'password' => $admin->forceFill(['password' => null])->save(),
        'email' => $admin->forceFill(['email_verified_at' => null])->save(),
        '2fa' => $admin->forceFill(['two_factor_confirmed_at' => null])->save(),
        'demoted' => $admin->removeRole('admin'),
        default => null,
    };
    SocialProviderStub::profile($this->http);
    $this->get(($this->start)())->assertSessionHasErrors('social')->assertSessionMissing('login.connection');
    $this->assertGuest();
})->with(['member link', 'default', 'password', 'email', '2fa', 'demoted']);

test('pausing staff sign-in during the challenge preserves the recovery code even with member login enabled', function () {
    $staff = User::factory()->withTwoFactor()->create()->givePermissionTo('admin.access');
    ($this->linked)($staff)->forceFill(['staff' => true])->save();
    ($this->settings)(['staff_social_google' => 'enabled']);
    SocialProviderStub::profile($this->http);
    $this->get(($this->start)())->assertRedirect(route('two-factor.login'));
    ($this->settings)(['staff_social_google' => 'paused']);
    $this->post(route('two-factor.login.store'), ['recovery_code' => 'recovery-code-1'])
        ->assertRedirect(route('login'))->assertSessionHasErrors('social');
    expect($staff->fresh()->recoveryCodes())->toContain('recovery-code-1');
    $this->assertGuest();
});

test('sign-in only allows linked members but rejects new and pending registrations', function () {
    $fields = ($this->signup)();
    ($this->settings)(['social_google' => 'login']);
    $this->post(route('register.store'), $fields)->assertSessionHasErrors('social');
    $this->assertDatabaseCount('users', 0);
    $this->get(route('register'))->assertDontSee(route('social.start', ['google', 'register']));
    $this->post(route('social.start', ['google', 'register']))->assertNotFound();
    $this->get(route('login'))->assertSee(route('social.start', ['google', 'login']));
    $member = User::factory()->create()->assignRole('candidate');
    ($this->linked)($member);
    SocialProviderStub::profile($this->http);
    $this->get(($this->start)())->assertRedirect();
    $this->assertAuthenticatedAs($member);
});

test('a pause prevents sign-in even during a pending provider exchange', function () {
    $callback = ($this->start)();
    ($this->settings)(['social_google' => 'paused']);
    $this->get($callback)->assertSessionHasErrors('social');
    $this->get(route('login'))->assertDontSee(route('social.start', ['google', 'login']));
    $this->post(route('social.start', ['google', 'login']))->assertNotFound();
    $this->assertGuest();
    $this->assertDatabaseCount('social_provider_days', 0);
});

test('public auth renders configured providers only and blocks disabled or invalid starts', function () {
    config(['services.google.enabled' => false, 'services.facebook.client_secret' => '']);
    foreach (['login', 'register'] as $intent) {
        $this->get(route($intent))->assertOk()->assertSee('LinkedIn')->assertDontSee('Google')->assertDontSee('Facebook');
        foreach (['google', 'facebook', 'unknown'] as $provider) {
            $this->post(route('social.start', [$provider, $intent]))->assertNotFound();
        }
    }
    $this->post('/auth/linkedin/link')->assertNotFound();
    $this->actingAs(User::factory()->create())->post(route('social.start', ['linkedin', 'login']))->assertRedirect();
    expect(session('social.flow'))->toBeNull();
});

test('social registration uses Fortify verification and later signs in by subject even when provider email changes', function ($provider, $role) {
    $fields = ($this->signup)($provider, $role, $provider === 'facebook' ? null : 'alex@example.org');
    $this->post(route('register.store'), ['role' => 'admin'] + $fields)->assertSessionHasErrors('role');
    $this->post(route('register.store'), ['password_confirmation' => 'other'] + $fields)->assertSessionHasErrors('password');
    expect(User::count())->toBe(0)->and(ConnectedAccount::count())->toBe(0);
    $this->post(route('register.store'), $fields + ['provider' => 'other', 'subject_hash' => 'spoof', 'email_verified_at' => now()])
        ->assertSessionHasNoErrors()->assertSessionMissing('social.signup')->assertRedirect();
    $user = User::sole();
    expect($user->hasVerifiedEmail())->toBeFalse()
        ->and($user->getRoleNames()->all())->toBe([$role])
        ->and($user->connectedAccounts()->sole()->subject_hash)->toBe(hash('sha256', 'Subject-AA'));
    $this->get(route('dashboard'))->assertRedirect(route('verification.notice'));
    $notice = Notification::sent($user, VerifyEmail::class)->sole();
    $this->get($notice->toMail($user)->actionUrl)->assertRedirect();
    $this->post(route('logout'));
    $this->withSession(['url.intended' => route('profile.edit')]);
    SocialProviderStub::profile($this->http, 'Subject-AA', 'changed@example.org');
    $callback = ($this->start)($provider);
    $old = session()->getId();
    $this->get($callback)->assertRedirect(route('profile.edit'))->assertSessionHas('security_session')
        ->assertSessionMissing('social.flow')->assertSessionMissing('auth.password_confirmed_at');
    $this->assertAuthenticatedAs($user);
    expect(session()->getId())->not->toBe($old)
        ->and($user->fresh()->email)->toBe('alex@example.org')
        ->and(LoginActivity::latest('id')->first()->outcome)->toBe($provider);
    $this->post(route('logout'));
    $this->get($callback)->assertRedirect(route('login'));
    $this->assertGuest();
    $this->assertDatabaseHas('social_provider_days', [
        'provider' => $provider, 'registrations' => 1, 'passwordless' => 0, 'sign_ins' => 1, 'links' => 0,
    ]);
})->with([['google', 'candidate'], ['linkedin', 'employer'], ['facebook', 'candidate']]);

test('only a valid social signup can omit a password and resume email verification after signing out', function () {
    $fields = ($this->signup)();
    unset($fields['password'], $fields['password_confirmation']);
    $this->post(route('register.store'), array_diff_key($fields, ['social_nonce' => true]))->assertSessionHasErrors('password');
    $this->post(route('register.store'), ['social_nonce' => 'fake'] + $fields)->assertSessionHasErrors('social');
    expect(User::count())->toBe(0);
    $this->post(route('register.store'), $fields)->assertSessionHasNoErrors();
    $account = User::sole();
    $this->assertDatabaseHas('social_provider_days', [
        'provider' => 'google', 'registrations' => 1, 'passwordless' => 1, 'sign_ins' => 0, 'links' => 0,
    ]);
    expect($account->password)->toBeNull();
    $this->post(route('logout'));
    $this->post(route('login.store'), ['email' => $account->email, 'password' => 'password'])->assertSessionHasErrors('email');
    $this->assertGuest();
    SocialProviderStub::profile($this->http);
    $this->get(($this->start)())->assertRedirect(route('verification.notice'));
    $this->get(route('dashboard'))->assertRedirect(route('verification.notice'));
    $this->get(route('security.connections.index'))->assertRedirect(route('verification.notice'));
    $this->post(route('security.code.send'))->assertRedirect(route('verification.notice'));
    $notice = Notification::sent($account, VerifyEmail::class)->sole();
    $this->get($notice->toMail($account)->actionUrl)->assertRedirect();
    $this->get(route('dashboard'))->assertOk();
});

test('matching emails cannot link, sign in, create duplicate users or overwrite a connection', function () {
    $user = User::factory()->create(['email' => 'alex@example.org'])->assignRole('candidate');
    SocialProviderStub::profile($this->http);
    $this->get(($this->start)())->assertRedirect(route('login'))->assertSessionHasErrors('social');
    $this->post(route('register.store'), ($this->signup)())->assertSessionHasErrors('email');
    expect(ConnectedAccount::count())->toBe(0);
    ($this->linked)($user);
    SocialProviderStub::profile($this->http);
    $this->get(($this->start)('google', 'register'))->assertRedirect(route('login'))->assertSessionHasErrors('social');
    $this->assertGuest();
    expect(User::count())->toBe(1);
});

test('a login must be initiated by the same guest with the same provider, state and a fresh grant', function () {
    SocialProviderStub::profile($this->http);
    $url = ($this->start)();
    $this->get(str_replace('?state=', '?state=wrong-', $url))->assertSessionHasErrors('social');
    $this->get($url)->assertSessionHasErrors('social');
    $this->get(str_replace('/google/', '/facebook/', ($this->start)()))->assertSessionHasErrors('social');
    $this->get(($this->start)().'&error=access_denied')->assertSessionHasErrors('social');
    $url = ($this->start)();
    $this->travel(11)->minutes();
    $this->get($url)->assertSessionHasErrors('social');
    $url = ($this->start)();
    $this->actingAs(User::factory()->create()->assignRole('candidate'))->get($url)->assertSessionHasErrors('connection');
    expect($this->http->count())->toBe(2)->and(ConnectedAccount::count())->toBe(0);
});

test('social login enforces verification, active status and non-staff access', function () {
    $member = User::factory()->unverified()->create()->assignRole('candidate');
    ($this->linked)($member);
    foreach ([[], ['email_verified_at' => now(), 'status' => UserStatus::Suspended], ['status' => UserStatus::Banned],
        ['status' => UserStatus::Active, 'staff_two_factor_required' => true], ['staff_two_factor_required' => false]] as $changes) {
        $member->forceFill($changes)->save();
        if ($changes === ['staff_two_factor_required' => false]) {
            $member->assignRole('admin');
        }
        SocialProviderStub::profile($this->http);
        $this->get(($this->start)())->assertRedirect(route('login'))->assertSessionHasErrors('social');
        $this->assertGuest();
    }
});

test('social login challenges through Fortify and rechecks the identity at the second factor', function ($change) {
    $member = User::factory()->withTwoFactor()->create()->assignRole('employer');
    $link = ($this->linked)($member);
    SocialProviderStub::profile($this->http);
    $this->get(($this->start)())->assertRedirect(route('two-factor.login'))->assertSessionHas('login.id', $member->id);
    $this->assertGuest();
    $this->post(route('two-factor.login.store'), ['recovery_code' => 'bad']);
    $this->assertGuest();
    match ($change) {
        'pause' => ($this->settings)(['social_google' => 'paused']),
        'remove' => $link->delete(),
        'expire' => $this->travel(6)->minutes(),
        'disable' => config(['services.google.enabled' => false]),
        'admin' => $member->assignRole('admin'),
        'version' => $member->increment('moderation_version'),
        default => null,
    };
    $response = $this->post(route('two-factor.login.store'), ['recovery_code' => 'recovery-code-1']);
    if ($change === 'none') {
        $this->assertDatabaseHas('social_provider_days', ['provider' => 'google', 'sign_ins' => 1]);
        $response->assertRedirect()->assertSessionHas('security_verified', $member->id);
        $this->assertAuthenticatedAs($member);
        expect(LoginActivity::latest('id')->first()->outcome)->toBe('two-factor');
    } else {
        $response->assertRedirect(route('login'))->assertSessionMissing('login.id')->assertSessionHasErrors('social');
        $this->assertDatabaseCount('social_provider_days', 0);
        expect($member->fresh()->recoveryCodes())->toContain('recovery-code-1');
        $this->assertGuest();
    }
})->with(['none', 'remove', 'expire', 'disable', 'version', 'admin', 'pause']);

test('signup cannot bypass restrictions, change an invitation or spend an invite on a duplicate identity', function () {
    ($this->settings)(['candidate_invite_only' => true, 'employer_registration' => false]);
    $this->get(route('register'))->assertDontSee('Sign up with');
    $this->post(route('social.start', ['google', 'register']))->assertForbidden();
    $invite = EarlyAccessInvitation::create(['email' => 'alex@example.org', 'role' => 'candidate']);
    $this->get(route('invitations.open', $invite->issue(2)))->assertRedirect();
    $fields = ($this->signup)() + ['invitation' => $invite->id];
    $this->post(route('register.store'), ['role' => 'employer'] + $fields)->assertSessionHasErrors('role');
    $this->post(route('register.store'), ['email' => 'wrong@example.org'] + $fields)->assertSessionHasErrors('role');
    $this->post(route('register.store'), ['social_nonce' => 'wrong'] + $fields)->assertSessionHasErrors('social');
    $other = User::factory()->create();
    $link = ($this->linked)($other);
    $this->post(route('register.store'), $fields)->assertSessionHasErrors('social');
    expect($invite->fresh()->uses)->toBe(0)->and(User::count())->toBe(1);
    $link->delete();
    $this->post(route('register.store'), ($this->signup)() + ['invitation' => $invite->id])->assertSessionHasNoErrors();
    expect($invite->fresh()->uses)->toBe(1)->and(User::count())->toBe(2);
});

test('expired, disabled or abandoned signup cannot be confirmed', function ($change) {
    $fields = ($this->signup)();
    match ($change) {
        'expire' => $this->travel(16)->minutes(),
        'disable' => config(['services.google.enabled' => false]),
        'abandon' => $this->get(route('register')),
    };
    $this->post(route('register.store'), $fields)->assertSessionHasErrors('social');
    expect(User::count())->toBe(0)->and(ConnectedAccount::count())->toBe(0);
})->with(['expire', 'disable', 'abandon']);

test('social signup preserves referral attribution and the signup opt-out', function ($skip) {
    $owner = User::factory()->create()->assignRole('candidate');
    $link = ReferralLink::issue($owner, null);
    $this->get(route('referrals.open', $link->code))->assertRedirect();
    $fields = ($this->signup)();
    $this->post(route('register.store'), $fields + ['skip_referral' => $skip])->assertSessionHasNoErrors();
    expect($link->referrals()->count())->toBe($skip ? 0 : 1);
})->with([true, false]);

test('an invitation expiring at the provider cannot be redeemed', function () {
    $invite = EarlyAccessInvitation::create(['email' => 'alex@example.org', 'role' => 'candidate']);
    $this->get(route('invitations.open', $invite->issue(2)))->assertRedirect();
    $url = ($this->start)('linkedin', 'register');
    $invite->forceFill(['expires_at' => now()->subMinute()])->save();
    $this->get($url)->assertSessionHasErrors('social')->assertSessionMissing('social.signup');
    expect($invite->fresh()->uses)->toBe(0);
});

test('a password recovery before email verification discards the unverified signup connection', function () {
    $this->post(route('register.store'), ($this->signup)())->assertSessionHasNoErrors();
    $member = User::sole();
    AccountSecurity::changePassword($member, 'replacement-password', false);
    expect(ConnectedAccount::count())->toBe(0);
});
