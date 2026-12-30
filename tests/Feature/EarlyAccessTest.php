<?php

use App\Models\AdminAuditEvent;
use App\Models\EarlyAccessInvitation;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Notifications\EarlyAccessInvite;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Exceptions\RoleDoesNotExist;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Notification::fake();
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->admin = User::factory()->create()->assignRole('admin');
    $this->signup = [
        'name' => 'Alex Lee', 'role' => 'candidate', 'email' => 'alex@example.com',
        'password' => 'password', 'password_confirmation' => 'password',
    ];
    $this->invite = ['type' => 'email', 'days' => 7, 'role' => 'candidate', 'email' => 'Alex@example.com'];
    $this->settings = function (array $changes) {
        $settings = PlatformSetting::findOrFail(1);
        $settings->options = $changes + $settings->options;
        $settings->save();
        request()->attributes->remove(PlatformSetting::class);
    };
});

test('role gates affect registration, employer calls to action and forged signups independently', function () {
    $this->get(route('register'))->assertOk()->assertDontSee('waitlist');
    ($this->settings)(['employer_invite_only' => true]);
    $this->get(route('register'))->assertSee('Join the employer waitlist')->assertSee('value="candidate"', false)->assertDontSee('value="employer"', false);
    $this->get(route('register', ['role' => 'employer']))->assertRedirect(route('early-access', ['role' => 'employer']));
    $this->get(route('employers'))->assertOk()->assertSee('Join employer waitlist');
    $this->get(route('pricing'))->assertOk()->assertSee(route('early-access', ['role' => 'employer']));
    $this->post(route('register.store'), ['role' => 'employer', 'email' => $this->admin->email] + $this->signup)
        ->assertSessionHasErrors('role')->assertSessionDoesntHaveErrors('email');
    $this->post(route('register.store'), ['role' => 'employer', 'invitation' => 123] + $this->signup)->assertSessionHasErrors('role');
    $this->post(route('register.store'), ['role' => 'employer'] + $this->signup)->assertSessionHasErrors('role');
    $this->post(route('register.store'), $this->signup)->assertSessionHasNoErrors();
    expect(auth()->user()->hasRole('candidate'))->toBeTrue();
});

test('waitlist requests are private, role specific, normalized and cannot reopen a declined request', function () {
    ($this->settings)(['candidate_invite_only' => true]);
    $this->get(route('early-access'))->assertOk()->assertSee('Join the waitlist')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    $url = route('early-access.store');
    $this->post($url, ['role' => 'employer'] + $this->invite)->assertSessionHasErrors('role');
    $this->post($url, $this->invite)->assertSessionHas('notice');
    $this->post($url, $this->signup)->assertSessionHas('notice');
    $this->post($url, ['email' => $this->admin->email] + $this->invite)->assertSessionHas('notice');
    $entry = EarlyAccessInvitation::sole();
    expect($entry->email)->toBe('alex@example.com')->and($entry->state())->toBe('pending');
    $this->actingAs($this->admin)->patch(route('admin.early-access.update', [$entry, 'decline']))->assertSessionHas('notice');
    $this->patch(route('admin.early-access.update', [$entry, 'approve']))->assertSessionHasErrors('invitation');
    auth()->logout();
    $this->post($url, $this->signup)->assertSessionHas('notice');
    expect($entry->refresh()->state())->toBe('declined');
    Notification::assertNothingSent();
});

test('waitlist approval sends a branded invitation and only the intended role and email can redeem it', function (string $role) {
    ($this->settings)(['candidate_invite_only' => true, 'employer_invite_only' => true]);
    $this->get(route('register'))->assertDontSee('register-user-button');
    $this->post(route('early-access.store'), ['role' => $role] + $this->invite);
    $entry = EarlyAccessInvitation::sole();
    $this->actingAs($this->admin)->get(route('admin.early-access.index', ['status' => 'pending', 'q' => 'alex']))
        ->assertOk()->assertSee('alex@example.com')->assertSee('Approve & invite');
    $this->post(route('admin.early-access.store'), ['role' => $role] + $this->invite)->assertSessionHasErrors('email');
    $this->patch(route('admin.early-access.update', [$entry, 'approve']))->assertSessionHasNoErrors();
    $this->patch(route('admin.early-access.update', [$entry, 'approve']))->assertSessionHasErrors('invitation');
    Notification::assertSentOnDemandOnce(EarlyAccessInvite::class);
    $mail = Notification::sent(new AnonymousNotifiable, EarlyAccessInvite::class)->sole()->toMail(new AnonymousNotifiable);
    expect((string) $mail->render())->toContain('Car Business Jobs', 'Create '.$role.' account');
    $token = basename($mail->actionUrl);
    expect($entry->refresh()->token_hash)->toBe(hash('sha256', $token))->and($entry->max_uses)->toBe(1);
    $this->get(route('admin.early-access.index'))->assertOk()->assertDontSee($token)->assertDontSee($entry->token_hash);
    $event = AdminAuditEvent::where('action', 'invite-approve')->sole();
    $this->get(route('admin.audit.show', $event))->assertOk()->assertSee('Waitlist request approved')->assertDontSee($token);
    auth()->logout();
    $this->get($mail->actionUrl)->assertHeader('Referrer-Policy', 'no-referrer')->assertRedirect(route('register', ['invited' => 1]));
    $this->get(route('register', ['invited' => 1]))->assertOk()->assertSee('alex@example.com')->assertSee('readonly')->assertDontSee($token);
    $data = ['invitation' => $entry->id, 'role' => $role] + $this->signup;
    $this->post(route('register.store'), ['password_confirmation' => 'incorrect'] + $data)->assertSessionHasErrors('password');
    $this->post(route('register.store'), ['email' => 'other@example.com'] + $data)->assertSessionHasErrors('role');
    $this->post(route('register.store'), ['role' => $role === 'candidate' ? 'employer' : 'candidate'] + $data)->assertSessionHasErrors('role');
    expect($entry->refresh()->uses)->toBe(0);
    $this->post(route('register.store'), $data)->assertSessionHasNoErrors()->assertSessionMissing(EarlyAccessInvitation::SESSION);
    $user = auth()->user();
    expect($user->getRoleNames()->all())->toBe([$role])->and($user->hasVerifiedEmail())->toBeFalse()
        ->and($entry->refresh()->state())->toBe('accepted')->and($entry->token_hash)->toBeNull();
    auth()->logout();
    $this->get($mail->actionUrl)->assertSessionHasErrors('invitation');
    $this->actingAs($user)->get(Notification::sent($user, VerifyEmail::class)->sole()->toMail($user)->actionUrl)->assertRedirect();
    expect($user->refresh()->hasVerifiedEmail())->toBeTrue();
})->with(['employer', 'candidate']);

test('resending and revoking invalidate open forms, old links and unsent notifications', function () {
    ($this->settings)(['candidate_invite_only' => true]);
    $this->actingAs($this->admin)->post(route('admin.early-access.store'), $this->invite + ['max_uses' => 20])->assertSessionHasNoErrors();
    $entry = EarlyAccessInvitation::sole();
    expect($entry->max_uses)->toBe(1);
    $receiver = new AnonymousNotifiable;
    $first = Notification::sent($receiver, EarlyAccessInvite::class)->sole();
    expect($first->shouldSend($receiver, 'mail'))->toBeTrue();
    $this->patch(route('admin.early-access.update', [$entry, 'resend']))->assertSessionHasNoErrors();
    $next = Notification::sent($receiver, EarlyAccessInvite::class)->last();
    expect($first->shouldSend($receiver, 'mail'))->toBeFalse();
    auth()->logout();
    $this->get($first->toMail($receiver)->actionUrl)->assertSessionHasErrors('invitation');
    $this->get($next->toMail($receiver)->actionUrl)->assertSessionHas(EarlyAccessInvitation::SESSION);
    $this->actingAs($this->admin)->patch(route('admin.early-access.update', [$entry, 'revoke']))->assertSessionHasNoErrors();
    auth()->logout();
    expect($next->shouldSend($receiver, 'mail'))->toBeFalse();
    $this->post(route('register.store'), $this->signup)->assertSessionHasErrors('role');
    expect($entry->refresh()->state())->toBe('revoked');
});

test('group links are limited, can be copied once and count only successful registrations', function () {
    ($this->settings)(['candidate_invite_only' => true]);
    $this->post(route('early-access.store'), $this->signup);
    $this->actingAs($this->admin)->post(route('admin.early-access.store'), ['type' => 'link', 'max_uses' => 2] + $this->invite)
        ->assertSessionHas('invitation_link');
    $link = session('invitation_link');
    $entry = EarlyAccessInvitation::whereNull('email')->sole();
    $this->get(route('admin.early-access.index'))->assertSee($link);
    $this->get(route('admin.early-access.index'))->assertDontSee($link);
    Notification::assertNothingSent();
    auth()->logout();
    foreach (['alex@example.com', 'pat@example.com'] as $email) {
        $this->get($link)->assertSessionHas(EarlyAccessInvitation::SESSION);
        $this->post(route('register.store'), ['email' => $email] + $this->signup)->assertSessionHasNoErrors();
        auth()->logout();
    }
    $this->get($link)->assertSessionHasErrors('invitation');
    $this->post(route('register.store'), ['email' => 'extra@example.com'] + $this->signup)->assertSessionHasErrors('role');
    expect($entry->refresh()->uses)->toBe(2)->and($entry->state())->toBe('accepted')
        ->and(EarlyAccessInvitation::whereNotNull('email')->sole()->state())->toBe('closed');
});

test('pausing and expiry override an invitation already opened in a browser', function () {
    $entry = new EarlyAccessInvitation(['role' => 'candidate']);
    $link = route('invitations.open', $entry->issue(1, 3));
    $this->get($link)->assertSessionHas(EarlyAccessInvitation::SESSION);
    ($this->settings)(['candidate_registration' => false, 'candidate_invite_only' => true]);
    $this->post(route('register.store'), $this->signup)->assertSessionHasErrors('role');
    $this->get($link)->assertSessionHasErrors('invitation');
    ($this->settings)(['candidate_registration' => true]);
    $this->get($link)->assertSessionHas(EarlyAccessInvitation::SESSION);
    $this->travel(25)->hours();
    $this->post(route('register.store'), $this->signup)->assertSessionHasErrors('role');
    $this->get($link)->assertSessionHasErrors('invitation');
    $this->actingAs($this->admin)->get(route('admin.early-access.index', ['status' => 'expired']))->assertOk()->assertSee('Group link');
    expect($entry->refresh()->uses)->toBe(0);
});

test('invitation use rolls back if account setup fails', function () {
    ($this->settings)(['candidate_invite_only' => true]);
    $entry = new EarlyAccessInvitation(['role' => 'candidate']);
    $this->get(route('invitations.open', $entry->issue(1)));
    Role::findByName('candidate')->delete();
    $this->withoutExceptionHandling();
    expect(fn () => $this->post(route('register.store'), $this->signup))->toThrow(RoleDoesNotExist::class);
    expect($entry->refresh()->available())->toBeTrue()->and($entry->uses)->toBe(0);
});

test('management requires account update permission and validates invitation limits and recipients', function () {
    $viewer = User::factory()->create()->givePermissionTo(['admin.access', 'users.view']);
    $this->actingAs($viewer)->get(route('admin.early-access.index'))->assertForbidden();
    $this->post(route('admin.early-access.store'), $this->invite)->assertForbidden();
    $this->actingAs($this->admin)->post(route('admin.early-access.store'), ['email' => $viewer->email] + $this->invite)->assertSessionHasErrors('email');
    $this->post(route('admin.early-access.store'), ['type' => 'link', 'days' => 0, 'max_uses' => 101, 'role' => 'admin'])->assertSessionHasErrors(['role', 'days', 'max_uses']);
    $this->assertDatabaseCount('early_access_invitations', 0);
    Notification::assertNothingSent();
});
