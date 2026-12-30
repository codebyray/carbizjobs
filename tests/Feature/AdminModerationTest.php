<?php

use App\Actions\ModerateAccount;
use App\Enums\NoticeTopic;
use App\Enums\UserStatus;
use App\Jobs\DeliverNotice;
use App\Jobs\SendJobAlert;
use App\Models\AdminAuditEvent;
use App\Models\Employer;
use App\Models\JobListing;
use App\Models\User;
use App\Notifications\PortalNotice;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Dom\HTMLDocument;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;

beforeEach(function () {
    $this->travelTo('2026-12-20 15:25:00 UTC');
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    Notification::fake();
    $this->admin = User::factory()->create()->assignRole('admin');
    $this->target = User::factory()->create()->assignRole('candidate');
    $this->show = route('admin.users.show', $this->target);
    $this->moderate = fn ($action, $user = null) => route('admin.users.moderate', [$user ?? $this->target, $action]);
    $this->reason = ['version' => 0, 'comment' => 'Duplicate accounts under review.'];
});

test('reset and account controls open dialogs with top right feedback instead of banners', function () {
    $this->actingAs($this->admin)->get($this->show)->assertOk()
        ->assertSeeInOrder(['Send password reset link', 'Account details', 'Account moderation'])
        ->assertSee('id="confirm-password-reset"', false)->assertSee('id="confirm-suspend"', false)
        ->assertSee('id="confirm-ban"', false)->assertSee('id="confirm-note"', false)
        ->assertDontSee('confirm(')->assertDontSee('support-action');
    $url = route('admin.users.support', [$this->target, 'password-reset']);
    // The feedback dialog also includes inert success and error toast templates.
    $accountToasts = function () {
        $response = $this->get($this->show)->assertOk()->assertDontSee('message success');

        return HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR)
            ->querySelectorAll('.employer > .portal-toast');
    };

    $this->post($url)->assertRedirect($this->show);
    $success = $accountToasts();
    expect($success->length)->toBe(1)
        ->and($success->item(0)->getAttribute('role'))->toBe('status')
        ->and($success->item(0)->textContent)->toContain('Password reset link sent')
        ->and($success->item(0)->querySelector('button[aria-label="Dismiss notification"]'))->not->toBeNull();
    expect($accountToasts()->length)->toBe(0);

    $this->post($url)->assertRedirect($this->show);
    $error = $accountToasts();
    expect($error->length)->toBe(1)
        ->and($error->item(0)->getAttribute('role'))->toBe('alert')
        ->and($error->item(0)->classList->contains('is-error'))->toBeTrue()
        ->and($error->item(0)->textContent)->toContain('Wait a minute');
    expect($accountToasts()->length)->toBe(0);
});

test('moderation requires separate authority and protects the acting and privileged accounts', function () {
    $staff = User::factory()->create()->givePermissionTo(['admin.access', 'users.view', 'users.update']);
    $this->actingAs($staff)->get($this->show)->assertDontSee('Account moderation');
    $this->post(($this->moderate)('ban'), $this->reason)->assertForbidden();
    $this->post(($this->moderate)('note'), $this->reason)->assertForbidden();
    $staff->givePermissionTo('users.moderate');
    $this->actingAs($staff->fresh())->post(($this->moderate)('ban', $this->admin), $this->reason)->assertForbidden();
    $this->actingAs($this->admin)->post(($this->moderate)('ban', $this->admin), $this->reason)->assertForbidden();
    $this->get(route('admin.users.show', $this->admin))->assertDontSee('Ban account');
    $this->assertDatabaseCount('admin_audit_events', 0);
    $other = User::factory()->create()->assignRole('admin');
    $this->post(($this->moderate)('ban', $other), $this->reason)->assertSessionHas('notice');
    $this->actingAs($other)->post(($this->moderate)('ban', $this->admin), $this->reason)->assertForbidden();
    expect($this->admin->fresh()->status)->toBe(UserStatus::Active);
});

test('status actions validate reasons, durations, permitted transitions and stale forms', function () {
    $this->actingAs($this->admin)->from($this->show);
    $this->post(($this->moderate)('suspend'), ['days' => 8, 'comment' => '  '])->assertSessionHasErrors(['comment', 'version', 'days']);
    $this->post(($this->moderate)('reinstate'), $this->reason)->assertSessionHasErrors('version');
    $this->post(($this->moderate)('expired'), $this->reason)->assertNotFound();
    $this->post(($this->moderate)('suspend'), ['days' => 1] + $this->reason)->assertSessionHas('notice');
    $this->post(($this->moderate)('ban'), $this->reason)->assertSessionHasErrors('version');
    $this->post(($this->moderate)('ban'), ['version' => 1] + $this->reason)->assertSessionHas('notice');
    $this->get($this->show)->assertSee('Reinstate account')->assertDontSee('Send password reset link')->assertDontSee('Suspend account');
    $this->travel(2)->days();
    app(ModerateAccount::class)->expireDue();
    expect($this->target->refresh()->status)->toBe(UserStatus::Banned)
        ->and($this->target->suspended_until)->toBeNull()
        ->and($this->target->notifications()->where('mail_status', 'skipped')->count())->toBe(1);
    $this->post(($this->moderate)('reinstate'), ['version' => 2] + $this->reason)->assertSessionHas('notice');
    expect($this->target->refresh()->status)->toBe(UserStatus::Active);
    $this->assertDatabaseCount('admin_audit_events', 3);
});

test('suspensions hide public listings, revoke credentials and expire once without republishing expired jobs', function () {
    $owner = User::factory()->create()->assignRole('employer');
    $company = Employer::factory()->active()->for($owner)->create();
    $job = JobListing::factory()->published()->for($company)->create(['workplace' => 'remote', 'city' => null, 'state_code' => null, 'zip_code' => null]);
    $expires = $job->expires_at;
    $short = $job->replicate(['slug']);
    $short->expires_at = now()->addHour();
    $short->save();
    $token = Password::createToken($owner);
    $this->actingAs($this->admin)->post(($this->moderate)('suspend', $owner), ['days' => 7] + $this->reason)->assertSessionHas('notice');
    expect($owner->refresh()->suspended_until->equalTo(now()->addDays(7)))->toBeTrue()
        ->and($owner->remember_token)->toBeNull()
        ->and(Password::tokenExists($owner, $token))->toBeFalse()
        ->and($company->publicOpenings()->count())->toBe(0)
        ->and(JobListing::visible()->count())->toBe(0);
    $this->assertDatabaseHas('admin_audit_events', ['actor_id' => $this->admin->id, 'subject_id' => $owner->id,
        'previous_status' => 'active', 'new_status' => 'suspended', 'outcome' => 'completed']);
    $moderator = app(ModerateAccount::class);
    $moderator->expireDue();
    expect($owner->refresh()->status)->toBe(UserStatus::Suspended);
    $this->travel(7)->days();
    $moderator->expireDue();
    $moderator->expireDue();
    expect($owner->refresh()->status)->toBe(UserStatus::Active)
        ->and($owner->suspended_until)->toBeNull()
        ->and($job->refresh()->expires_at->equalTo($expires))->toBeTrue()
        ->and(JobListing::visible()->pluck('id')->all())->toBe([$job->id])
        ->and(AdminAuditEvent::whereNull('actor_id')->where('action', 'expired')->count())->toBe(1);
});

test('private notes stay encrypted and separate from verified account mail and inbox', function () {
    $this->actingAs($this->admin)->post(($this->moderate)('note'), ['comment' => 'Private case 123'])->assertSessionHas('notice');
    $this->assertDatabaseCount('notifications', 0);
    $event = AdminAuditEvent::sole();
    expect($event->getRawOriginal('comment'))->not->toContain('Private case 123')
        ->and($event->toArray())->not->toHaveKey('comment');
    $this->get($this->show)->assertSee('Private case 123');
    $this->post(($this->moderate)('suspend'), ['days' => 0] + $this->reason)->assertSessionHas('notice');
    $notice = $this->target->notifications()->sole();
    (new DeliverNotice($notice->id))->handle();
    Notification::assertSentTo($this->target, PortalNotice::class, function ($mail) {
        $html = (string) $mail->toMail($this->target)->render();
        expect($html)->toContain('Duplicate accounts under review.')->not->toContain('Private case 123');

        return $mail->topic === NoticeTopic::AccountStatus;
    });
    $this->travel(45)->days();
    app(ModerateAccount::class)->expireDue();
    expect($this->target->refresh()->status)->toBe(UserStatus::Suspended)
        ->and($this->target->inbox()->sole()->data['message'])->not->toContain('Private case');
    $staff = User::factory()->create()->givePermissionTo(['admin.access', 'users.view', 'users.update']);
    $this->actingAs($staff)->get($this->show)->assertDontSee('Private case')->assertDontSee('Duplicate accounts');
});

test('unverified addresses do not receive reasons and queued alerts preserve their settings', function () {
    $this->target->forceFill(['email_verified_at' => null])->save();
    $alert = $this->target->jobAlerts()->create(['name' => 'Test', 'filters' => [], 'is_enabled' => true]);
    $alert->forceFill(['next_check_at' => now()])->save();
    $this->actingAs($this->admin)->post(($this->moderate)('ban'), $this->reason)->assertSessionHas('notice');
    (new SendJobAlert($alert->id))->handle();
    expect($alert->refresh()->is_enabled)->toBeTrue();
    $this->assertDatabaseCount('notifications', 0);
});

test('a restriction invalidates sessions even after manual reinstatement', function () {
    $this->actingAs($this->admin)->post(($this->moderate)('ban'), $this->reason);
    $this->post(($this->moderate)('reinstate'), ['version' => 1] + $this->reason)->assertSessionHas('notice');
    Auth::forgetGuards();
    $this->withSession([Auth::guard()->getName() => $this->target->id, 'account_version' => 0])
        ->get(route('dashboard'))->assertRedirect(route('login'));
    $this->assertGuest();
    $this->post(route('login.store'), ['email' => $this->target->email, 'password' => 'password'])->assertSessionHas('account_version', 2);
    $this->get(route('dashboard'))->assertOk();
});

test('an unfinished two-factor challenge cannot resume after a ban and reinstatement', function () {
    $user = User::factory()->withTwoFactor()->create();
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(route('two-factor.login'));
    $moderator = app(ModerateAccount::class);
    $moderator->handle($this->admin, $user, 'ban', $this->reason);
    $moderator->handle($this->admin, $user, 'reinstate', ['version' => 1] + $this->reason);
    $this->post(route('two-factor.login.store'), ['recovery_code' => 'recovery-code-1'])->assertForbidden();
    $this->assertGuest();
});
