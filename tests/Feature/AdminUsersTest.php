<?php

use App\Enums\UserStatus;
use App\Models\AdminAuditEvent;
use App\Models\Employer;
use App\Models\JobListing;
use App\Models\User;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;

beforeEach(function () {
    $this->travelTo('2026-12-20 15:25:00 UTC');
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    Notification::fake();
    $this->admin = User::factory()->create()->assignRole('admin');
    $this->candidate = User::factory()->unverified()->create(['name' => 'Casey Morgan', 'email' => 'casey_morgan@example.com'])->assignRole('candidate');
    $this->owner = User::factory()->create(['name' => 'Jordan Lee'])->assignRole('employer');
    $this->index = route('admin.users.index');
    $this->show = route('admin.users.show', $this->candidate);
    $this->verify = route('admin.users.support', [$this->candidate, 'verification']);
    $this->resetLink = route('admin.users.support', [$this->candidate, 'password-reset']);
});

test('only verified staff with access and user permissions can view accounts or request links', function () {
    $this->get($this->index)->assertRedirect(route('login'));
    foreach ([$this->owner, User::factory()->create()->assignRole('candidate'), User::factory()->create()->givePermissionTo('users.view')] as $user) {
        $this->actingAs($user)->get($this->index)->assertForbidden();
        $this->get($this->show)->assertForbidden();
        $this->post($this->resetLink)->assertForbidden();
    }
    $this->actingAs(User::factory()->unverified()->create()->assignRole('admin'))->get($this->index)->assertRedirect();
    $staff = User::factory()->create()->givePermissionTo(['admin.access', 'users.update']);
    $this->actingAs($staff)->get(route('admin.dashboard'))->assertDontSee($this->index);
    $this->get($this->show)->assertForbidden();
    $this->post($this->verify)->assertForbidden();
    $staff->revokePermissionTo('users.update')->givePermissionTo('users.view');
    $this->actingAs($staff->fresh())->get($this->index)->assertOk();
    $this->get($this->show)->assertOk()->assertDontSee('Sign-in support')->assertDontSee('Recent support requests');
    $this->post($this->verify)->assertForbidden();
    $this->post($this->resetLink)->assertForbidden();
    $this->assertDatabaseCount('admin_audit_events', 0);
    Notification::assertNothingSent();
});

test('user directory filters and paginates while retaining search context on detail links', function () {
    $this->owner->forceFill(['last_login_at' => now()])->save();
    $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertSee($this->index);
    $this->get($this->index.'?sort=login')->assertOk()->assertSeeInOrder([$this->owner->email, $this->candidate->email])
        ->assertSee('Unverified')->assertDontSee($this->owner->password);
    $params = ['q' => 'CASEY_', 'role' => 'candidate', 'status' => 'active', 'verification' => 'unverified'];
    $list = route('admin.users.index', $params);
    $detail = route('admin.users.show', ['user' => $this->candidate] + $params);
    $this->get($list)->assertOk()->assertSee($detail)->assertSee($this->candidate->email)->assertDontSee($this->owner->email);
    $this->get($detail)->assertSee($list);
    $this->get($this->index.'?q=Morgan')->assertSee($this->candidate->email);
    $this->get($this->index.'?q='.$this->owner->id)->assertSee($this->owner->email);
    $this->get($this->index.'?q=%25')->assertSee('No users found');
    $this->get($this->index.'?verification=verified')->assertDontSee($this->candidate->email);
    $this->getJson($this->index.'?role=unknown&status=broken&sort=wrong&verification=bad')
        ->assertJsonValidationErrors(['role', 'status', 'sort', 'verification']);
    User::factory()->count(16)->create()->each(fn ($user) => $user->assignRole('candidate'));
    $page = $this->get($this->index.'?role=candidate')->assertOk()->viewData('users');
    expect($page->total())->toBe(17)->and($page->count())->toBe(15)->and($page->nextPageUrl())->toContain('role=candidate');
    $this->get($page->nextPageUrl())->assertSee($this->candidate->email);
});

test('a successful login is recorded without editing the profile and failed attempts do not count', function () {
    $this->travel(1)->hour();
    $this->post(route('login.store'), ['email' => $this->owner->email, 'password' => 'incorrect'])->assertSessionHasErrors('email');
    expect($this->owner->fresh()->last_login_at)->toBeNull();
    $this->post(route('login.store'), ['email' => $this->owner->email, 'password' => 'password'])->assertSessionHasNoErrors();
    expect($this->owner->fresh()->last_login_at->equalTo(now()))->toBeTrue()
        ->and($this->owner->fresh()->updated_at->equalTo($this->owner->updated_at))->toBeTrue();
    // View the account from a separate admin session.
    $this->flushSession();
    $this->actingAs($this->admin)->get(route('admin.users.show', $this->owner))->assertSee('16:25 UTC');
});

test('only a completed two-factor login on an active account updates login history', function (bool $active) {
    $user = User::factory()->withTwoFactor()->create();
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(route('two-factor.login'));
    expect($user->fresh()->last_login_at)->toBeNull();
    if (! $active) {
        $user->forceFill(['status' => UserStatus::Suspended])->save();
    }
    $response = $this->post(route('two-factor.login.store'), ['recovery_code' => 'recovery-code-1']);
    if ($active) {
        $response->assertRedirect();
        $this->assertAuthenticatedAs($user);
        expect($user->fresh()->last_login_at->equalTo(now()))->toBeTrue();
    } else {
        $response->assertForbidden();
        $this->assertGuest();
        expect($user->fresh()->last_login_at)->toBeNull();
    }
})->with([true, false]);

test('inactive accounts stay searchable but cannot sign in or receive support links', function (UserStatus $status) {
    $this->candidate->forceFill(['status' => $status])->save();
    $this->post(route('login.store'), ['email' => $this->candidate->email, 'password' => 'password'])->assertSessionHasErrors('email');
    $this->assertGuest();
    expect(Auth::getProvider()->retrieveById($this->candidate->id))->toBeNull();
    $this->actingAs($this->admin)->get($this->index.'?status='.$status->value)->assertOk()
        ->assertSee($this->candidate->email)->assertDontSee($this->owner->email);
    $this->get($this->show)->assertSee('only for active accounts')->assertDontSee('Confirm and send');
    $this->post($this->verify)->assertSessionHasErrors('support');
    $this->post($this->resetLink)->assertSessionHasErrors('support');
    Notification::assertNothingSent();
    expect(AdminAuditEvent::where('outcome', 'inactive')->count())->toBe(2);
})->with([UserStatus::Suspended, UserStatus::Banned]);

test('employer profiles list associated companies and submitted jobs within existing moderation permissions', function () {
    $company = Employer::factory()->active()->for($this->owner)->create(['name' => 'Example Automotive']);
    $other = Employer::factory()->active()->create();
    $fields = ['workplace' => 'remote', 'city' => null, 'state_code' => null, 'zip_code' => null];
    $job = JobListing::factory()->published()->for($company)->create($fields + ['title' => 'Service Advisor']);
    JobListing::factory()->for($company)->create($fields + ['title' => 'Private draft']);
    JobListing::factory()->published()->for($other)->create($fields + ['title' => 'Other listing']);
    $url = route('admin.users.show', $this->owner);
    $this->actingAs($this->admin)->get($url)->assertOk()->assertSee(route('admin.companies.show', $company))
        ->assertSee(route('admin.listings.show', $job))->assertDontSee('Private draft')->assertDontSee('Other listing');
    $this->get(route('admin.companies.show', $company))->assertSee($url);
    $staff = User::factory()->create()->givePermissionTo(['admin.access', 'users.view', 'employers.view']);
    $this->actingAs($staff)->get($url)->assertSee($company->name)->assertDontSee($job->title);
    $staff->revokePermissionTo('employers.view');
    $this->actingAs($staff->fresh())->get($url)->assertDontSee($company->name);
});

test('candidate activity is permission scoped and never shows tracker notes or searches', function () {
    $this->candidate->applications()->create(['notes' => 'Private interview details', 'label' => 'My personal label']);
    $this->candidate->jobAlerts()->create(['name' => 'Private role', 'filters' => ['q' => 'Private keyword'], 'is_enabled' => true]);
    $this->actingAs($this->admin)->get($this->show)->assertOk()->assertSee('Candidate activity')
        ->assertDontSee('Private interview details')->assertDontSee('Private role')->assertDontSee('Private keyword')
        ->assertDontSee('My personal label')->assertViewHas('activity', fn ($activity) => $activity['Tracked jobs'] === 1 && $activity['Active job alerts'] === 1);
    $staff = User::factory()->create()->givePermissionTo(['admin.access', 'users.view', 'candidates.view']);
    $this->actingAs($staff)->get($this->show)->assertSee('Candidate activity')->assertDontSee('Tracked jobs');
    $staff->revokePermissionTo('candidates.view');
    $this->actingAs($staff->fresh())->get($this->show)->assertDontSee('Candidate activity');
});

test('resending a verification email uses the stored address, respects throttling across staff and audits outcomes', function () {
    $this->actingAs($this->admin)->get($this->show)->assertSee('Resend verification email');
    $this->post($this->verify, ['email' => $this->owner->email])->assertRedirect($this->show)->assertSessionHas('notice');
    $notice = Notification::sent($this->candidate, VerifyEmail::class)->sole();
    $link = $notice->toMail($this->candidate)->actionUrl;
    expect($link)->toContain('signature=')->and($this->candidate->fresh()->hasVerifiedEmail())->toBeFalse();
    $this->actingAs(User::factory()->create()->assignRole('admin'))->post($this->verify)->assertSessionHasErrors('support');
    Notification::assertCount(1);
    $this->assertDatabaseHas('admin_audit_events', [
        'actor_id' => $this->admin->id, 'subject_id' => $this->candidate->id,
        'subject_type' => User::class, 'action' => 'verification', 'outcome' => 'sent',
    ]);
    $this->get($this->show)->assertSee('Rate limited')->assertSee($this->admin->name)->assertDontSee('signature=');
    $this->actingAs($this->candidate)->get($link)->assertRedirect();
    expect($this->candidate->fresh()->hasVerifiedEmail())->toBeTrue();
    $this->actingAs($this->admin)->post($this->verify)->assertSessionHasErrors('support');
    $this->get($this->show)->assertDontSee('Resend verification email');
    Notification::assertCount(1);
});

test('the reset action uses the broker and never writes the token to the audit record or profile', function () {
    $password = $this->candidate->password;
    $this->actingAs($this->admin)->post($this->resetLink, ['email' => $this->owner->email])->assertSessionHas('notice');
    $notice = Notification::sent($this->candidate, ResetPassword::class)->sole();
    expect(Password::tokenExists($this->candidate, $notice->token))->toBeTrue()
        ->and($this->candidate->fresh()->password)->toBe($password)
        ->and(AdminAuditEvent::sole()->toJson())->not->toContain($notice->token, $this->candidate->email);
    $this->get($this->show)->assertSee('Password reset link')->assertDontSee($notice->token);
    $this->post($this->resetLink)->assertSessionHasErrors('support');
    Notification::assertCount(1);
    $this->travelWithRedisCache(61);
    $this->post($this->resetLink)->assertSessionHas('notice');
    Notification::assertCount(2);
});

test('failed mail is reported safely without recording transport details', function () {
    Password::shouldReceive('sendResetLink')->once()->andThrow(new RuntimeException('private message contents'));
    $this->actingAs($this->admin)->post($this->resetLink)->assertSessionHasErrors('support');
    expect(AdminAuditEvent::sole()->outcome)->toBe('failed');
    $this->get($this->show)->assertSee('Failed')->assertDontSee('private message contents');
});
