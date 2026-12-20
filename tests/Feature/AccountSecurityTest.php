<?php

use App\Actions\Fortify\ResetUserPassword;
use App\Enums\NoticeTopic;
use App\Models\AdminAuditEvent;
use App\Models\LoginActivity;
use App\Models\User;
use App\Services\AccountSecurity;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Auth\Events\Failed;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->admin = User::factory()->create()->assignRole('admin');
    $this->account = User::factory()->create()->assignRole('candidate');
    $this->credentials = ['email' => $this->account->email, 'password' => 'password'];
    $this->change = fn (string $action, ?User $account = null) => route('admin.users.security.change', [$account ?? $this->account, $action]);
    $this->reason = ['version' => 0, 'comment' => 'Reported lost device'];
    $this->sessionData = fn (int $id) => [Auth::guard()->getName() => $this->account->id, 'security_session' => $id, 'account_version' => 0];
});

test('real sign-ins survive session rotation, track activity and record explicit logout without credentials', function () {
    $this->withHeader('User-Agent', 'Macintosh Firefox/150.0 private-suffix')->post(route('login.store'), $this->credentials)
        ->assertSessionHas('security_session');
    $activity = LoginActivity::sole();
    expect($activity->device)->toBe('Firefox on macOS')
        ->and($activity->ip)->toBe('127.0.0.1')
        ->and($activity->id)->toBe(session('security_session'));
    $stored = json_encode(DB::table('login_activities')->first());
    expect($stored)->not->toContain('127.0.0.1', 'private-suffix', $this->account->email, 'password', session()->getId());
    $this->travel(2)->minutes();
    $this->get(route('dashboard'))->assertOk();
    expect($activity->fresh()->last_active_at->gt($activity->last_active_at))->toBeTrue();
    $this->withSession(['auth.password_confirmed_at' => time()])->get(route('security.sessions'))
        ->assertOk()->assertSee('This session')->assertSee('Firefox on macOS')->assertDontSee('Revoke session');
    $this->post(route('logout'));
    expect(LoginActivity::sole()->end_reason)->toBe('Signed out');
});

test('failures include password and second factor but never passwords or submitted unknown identifiers', function () {
    $this->post(route('login.store'), ['email' => 'unknown@example.org', 'password' => 'private-pass']);
    $this->post(route('login.store'), ['password' => 'wrong'] + $this->credentials);
    $staff = User::factory()->withTwoFactor()->create();
    $this->post(route('login.store'), ['email' => $staff->email, 'password' => 'password']);
    $this->post(route('two-factor.login.store'), ['recovery_code' => 'wrong']);
    event(new Failed('web', $staff, []));
    expect(LoginActivity::orderBy('id')->pluck('outcome')->all())->toBe(['failed', 'failed', 'challenge-failed'])
        ->and(LoginActivity::orderBy('id')->pluck('user_id')->all())->toBe([null, $this->account->id, $staff->id]);
    $this->actingAs($this->admin)->get(route('admin.users.history', ['result' => 'failed']))
        ->assertOk()->assertSee('Unmatched account')->assertSee('2FA failed')->assertDontSee('unknown@example.org');
    $this->get(route('admin.users.history', ['result' => 'success']))->assertDontSee('Password failed');
});

test('repeated failures and unfamiliar browser combinations trigger required, rate-limited inbox and mail alerts', function () {
    for ($i = 0; $i < 7; $i++) {
        AccountSecurity::failed($this->account, 'failed');
    }
    $notice = $this->account->inbox()->sole();
    expect($notice->topic)->toBe(NoticeTopic::Security->value)->and($notice->mail_status)->toBe('pending');
    $this->post(route('login.store'), $this->credentials);
    $this->post(route('logout'));
    $this->withHeader('User-Agent', 'Android Chrome/120')->post(route('login.store'), $this->credentials);
    $this->post(route('logout'));
    $this->withHeader('User-Agent', 'Android Chrome/121')->post(route('login.store'), $this->credentials);
    expect($this->account->inbox()->count())->toBe(2)
        ->and($this->account->inbox()->first()->data['message'])->toContain('Chrome on Android');
});

test('admin access requires dedicated permission and staff management is protected', function () {
    $staff = User::factory()->create()->givePermissionTo(['admin.access', 'users.view']);
    $this->actingAs($staff)->get(route('admin.users.history'))->assertForbidden();
    $this->get(route('admin.users.security', $this->account))->assertForbidden();
    $this->post(($this->change)('sessions-revoked'), $this->reason)->assertForbidden();
    $staff->givePermissionTo('users.security');
    $this->actingAs($staff->fresh())->post(($this->change)('sessions-revoked', $this->admin), $this->reason)->assertForbidden();
    $this->actingAs($this->admin)->post(($this->change)('sessions-revoked', $this->admin), $this->reason)->assertForbidden();
    $this->post(($this->change)('two-factor-required'), $this->reason)->assertForbidden();
    $this->post(($this->change)('sessions-revoked'), [])->assertSessionHasErrors(['version', 'comment']);
    $this->assertDatabaseCount('admin_audit_events', 0);
});

test('revoking a single session is scoped and enforced on the next request without terminating other active devices', function () {
    AccountSecurity::start($this->account, 'login');
    $first = session('security_session');
    AccountSecurity::start($this->account, 'login');
    $second = session('security_session');
    session()->flush();
    $this->actingAs($this->admin)->get(route('admin.users.security', $this->account))
        ->assertOk()->assertSee('Revoke session')->assertSee('Sign out all devices')->assertSee('account-dialog');
    $data = $this->reason + ['activity' => $first];
    $this->post(($this->change)('session-revoked', User::factory()->create()), $data)->assertSessionHasErrors('activity');
    $this->post(($this->change)('session-revoked'), $data)->assertSessionHas('notice');
    $this->get(route('admin.users.security', $this->account))->assertSee('portal-toast');
    $this->post(($this->change)('session-revoked'), $data)->assertSessionHasErrors('activity');
    expect($this->account->fresh()->remember_token)->toBeNull()
        ->and(AdminAuditEvent::sole()->comment)->toBe($data['comment'])
        ->and(AdminAuditEvent::sole()->action)->toBe('session-revoked')
        ->and(LoginActivity::activeFor($this->account)->sole()->id)->toBe($second);
    Auth::forgetGuards();
    $this->withSession(($this->sessionData)($first))->get(route('dashboard'))->assertRedirect(route('login'));
    Auth::forgetGuards();
    $this->withSession(($this->sessionData)($second))->get(route('dashboard'))->assertOk();
});

test('force logout invalidates both tracked and legacy sessions and rejects stale forms', function () {
    AccountSecurity::start($this->account, 'login');
    session()->flush();
    $this->actingAs($this->admin)->post(($this->change)('sessions-revoked'), $this->reason)->assertSessionHas('notice');
    $this->post(($this->change)('sessions-revoked'), $this->reason)->assertSessionHasErrors('version');
    expect(LoginActivity::sole()->ended_at)->not->toBeNull()
        ->and(AdminAuditEvent::sole()->action)->toBe('sessions-revoked');
    Auth::forgetGuards();
    $this->withSession([Auth::guard()->getName() => $this->account->id])->get(route('dashboard'))->assertRedirect(route('login'));
});

test('staff two factor requires enrollment and verified sessions and prevents disabling via Fortify', function () {
    $staff = User::factory()->create()->assignRole('admin');
    $this->actingAs($this->admin)->get(route('admin.users.security', $staff))->assertOk()->assertSee('Require 2FA');
    $this->post(($this->change)('two-factor-required', $staff), $this->reason)->assertSessionHas('notice');
    $this->actingAs($staff->fresh())->get(route('admin.dashboard'))->assertRedirect(route('security.edit'));
    $this->withSession(['auth.password_confirmed_at' => time()])->get(route('security.edit'))->assertOk()->assertSee('Enable 2FA');
    $staff->forceFill(['two_factor_secret' => encrypt('secret'), 'two_factor_confirmed_at' => now(),
        'two_factor_recovery_codes' => encrypt(json_encode(['recovery-code-1']))])->save();
    $this->actingAs($staff->fresh())->get(route('admin.dashboard'))->assertRedirect(route('login'));
    $this->post(route('login.store'), ['email' => $staff->email, 'password' => 'password'])->assertRedirect(route('two-factor.login'));
    $this->post(route('two-factor.login.store'), ['recovery_code' => 'recovery-code-1'])->assertSessionHas('security_verified', $staff->id);
    $this->get(route('admin.dashboard'))->assertOk();
    $this->withSession(['auth.password_confirmed_at' => time()])->get(route('security.edit'))->assertOk()->assertDontSee('Disable 2FA');
    $this->delete(route('two-factor.disable'))->assertForbidden();
    expect($staff->fresh()->hasEnabledTwoFactorAuthentication())->toBeTrue();
    session()->flush();
    $this->actingAs($this->admin)->post(($this->change)('two-factor-optional', $staff), ['version' => 1] + $this->reason)->assertSessionHas('notice');
    expect($staff->fresh()->staff_two_factor_required)->toBeFalse()->and($staff->fresh()->hasEnabledTwoFactorAuthentication())->toBeTrue();
});

test('users may only revoke another session of their own after confirming their password', function () {
    AccountSecurity::start($this->admin, 'login');
    $other = session('security_session');
    AccountSecurity::start($this->account, 'login');
    $older = session('security_session');
    AccountSecurity::start($this->account, 'login');
    $current = session('security_session');
    $this->actingAs($this->account)->get(route('security.sessions'))->assertRedirect(route('password.confirm'));
    $this->withSession(['auth.password_confirmed_at' => time()])->get(route('security.sessions'))->assertOk()->assertSee('Revoke session');
    foreach ([$other, $current] as $id) {
        $this->post(route('security.revoke'), ['activity' => $id])->assertSessionHasErrors('activity');
    }
    $this->post(route('security.revoke'), ['activity' => $older])->assertSessionHas('notice');
    expect(LoginActivity::activeFor($this->account)->sole()->id)->toBe($current);
});

test('a password change preserves the confirmed device and a password reset ends every session', function () {
    AccountSecurity::start($this->account, 'login');
    AccountSecurity::start($this->account, 'login');
    $id = session('security_session');
    $this->actingAs($this->account);
    Livewire::test('pages::settings.security')
        ->set('current_password', 'password')->set('password', 'new-password')
        ->set('password_confirmation', 'new-password')->call('updatePassword')->assertHasNoErrors();
    $account = $this->account->fresh();
    expect(LoginActivity::activeFor($account)->sole()->id)->toBe($id)
        ->and($account->remember_token)->toBeNull();
    app(ResetUserPassword::class)->reset($account, ['password' => 'reset-password', 'password_confirmation' => 'reset-password']);
    expect(LoginActivity::activeFor($account)->exists())->toBeFalse();
});

test('pre-existing sessions register once without triggering new sign-in alerts', function () {
    $this->withSession([Auth::guard()->getName() => $this->account->id])->get(route('dashboard'))->assertOk();
    $this->get(route('dashboard'))->assertOk();
    expect(LoginActivity::sole()->outcome)->toBe('existing')
        ->and($this->account->inbox()->count())->toBe(0);
});

test('expired or missing session records fail closed and old login activity is pruned', function () {
    $this->post(route('login.store'), $this->credentials);
    $this->travel(config('session.lifetime') + 1)->minutes();
    $this->get(route('dashboard'))->assertRedirect(route('login'));
    $this->post(route('login.store'), $this->credentials);
    LoginActivity::whereKey(session('security_session'))->delete();
    $this->get(route('dashboard'))->assertRedirect(route('login'));
    $this->travel(91)->days();
    LoginActivity::pruneHistory();
    $this->assertDatabaseCount('login_activities', 0);
});
