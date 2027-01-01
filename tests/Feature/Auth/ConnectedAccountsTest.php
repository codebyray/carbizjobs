<?php

use App\Enums\SocialProvider;
use App\Enums\UserStatus;
use App\Models\AdminAuditEvent;
use App\Models\ConnectedAccount;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Services\AccountSecurity;
use Database\Seeders\RolesAndPermissionsSeeder;
use GuzzleHttp\Psr7\Response;
use Tests\SocialProviderStub;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->candidate = User::factory()->create()->assignRole('candidate');
    $this->employer = User::factory()->create()->assignRole('employer');
    $this->index = route('security.connections.index');
    $this->confirm = route('security.connections.confirm');
    $this->http = SocialProviderStub::configure();
    $this->enter = fn ($user) => $this->actingAs($user)->withSession(['auth.password_confirmed_at' => now()->timestamp]);
    $this->start = function ($provider = 'google') {
        $url = $this->post(route('security.connections.start', $provider))->assertRedirect()->headers->get('Location');
        parse_str(parse_url($url, PHP_URL_QUERY), $query);
        expect($query['client_id'])->toBe('test-'.$provider)
            ->and($query['redirect_uri'])->toBe(route('social.callback', $provider))
            ->and($query['state'])->not->toBeEmpty()
            ->and($url)->not->toContain('client-secret', 'calendar');
        if ($provider === 'google') {
            expect($query['code_challenge_method'])->toBe('S256');
        }

        return $query['redirect_uri'].'?code=one-time-code&state='.$query['state'];
    };
    $this->review = function ($provider = 'google', $subject = 'Subject-AA', $email = 'alex@example.org') {
        SocialProviderStub::profile($this->http, $subject, $email);
        $this->get(($this->start)($provider))->assertRedirect($this->index)->assertSessionHasNoErrors()
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertSessionMissing('state')->assertSessionMissing('code_verifier');

        return ['action' => 'connect', 'nonce' => session('social.review.nonce')];
    };
});

test('staff confirm their password and second factor before linking and audit both actions without identity data', function () {
    $staff = User::factory()->withTwoFactor()->create()->assignRole('admin');
    $this->actingAs($staff)->get($this->index)->assertForbidden();
    $this->withSession(['security_verified' => $staff->id])->get($this->index)->assertRedirect(route('password.confirm'));
    ($this->enter)($staff)->get($this->index)->assertOk()->assertDontSee('Connect Google');
    $this->post(route('security.connections.start', 'google'))->assertNotFound();
    $this->put(route('admin.platform.social.update', 'google'), [
        'revision' => 1, 'mode' => 'enabled', 'audience' => 'staff',
    ])->assertSessionHasNoErrors();
    $this->get($this->index)->assertSee('Connect Google');
    $this->post($this->confirm, ($this->review)())->assertSessionHasNoErrors();
    $link = $staff->connectedAccounts()->sole();
    expect($link->staff)->toBeTrue();
    $this->delete(route('security.connections.destroy', $link))->assertSessionHasNoErrors();
    $events = AdminAuditEvent::whereIn('action', ['staff-connected', 'staff-disconnected'])->orderBy('id')->get();
    expect($events->pluck('actor_id')->all())->toBe([$staff->id, $staff->id])
        ->and($events->first()->change_set)->toBe(['Google' => [null, 'Staff']])
        ->and($events->last()->change_set)->toBe(['Google' => ['Staff', null]]);
});

test('staff policy is rechecked after connection review and recovery removes audited staff links', function () {
    $staff = User::factory()->withTwoFactor()->create()->assignRole('admin');
    ($this->enter)($staff)->withSession(['security_verified' => $staff->id]);
    $update = route('admin.platform.social.update', 'linkedin');
    $this->put($update, ['revision' => 1, 'mode' => 'enabled', 'audience' => 'staff'])->assertSessionHasNoErrors();
    $pending = ($this->review)('linkedin');
    $this->put($update, ['revision' => 2, 'mode' => 'login', 'audience' => 'staff'])->assertSessionHasNoErrors();
    $this->post($this->confirm, $pending)->assertNotFound();
    $this->assertDatabaseCount('connected_accounts', 0);
    $staff->connectedAccounts()->forceCreate(['provider' => 'linkedin', 'staff' => true, 'subject_hash' => hash('sha256', 'Subject-AA')]);
    AccountSecurity::changePassword($staff, 'BackupPass123!', false, true);
    $this->assertDatabaseCount('connected_accounts', 0);
    expect(AdminAuditEvent::where('action', 'staff-disconnected')->sole()->comment)->toContain('password recovery');
});

test('sign-in only refuses new connections including a pending review', function () {
    ($this->enter)($this->candidate);
    $review = ($this->review)();
    $settings = PlatformSetting::findOrFail(1);
    $settings->options = ['social_google' => 'login'];
    $settings->save();
    $this->post($this->confirm, $review)->assertNotFound();
    $this->get($this->index)->assertDontSee('Connect Google')->assertSee('Connect LinkedIn');
    $this->post(route('security.connections.start', 'google'))->assertNotFound();
    $this->assertDatabaseCount('connected_accounts', 0);
    $this->assertDatabaseCount('social_provider_days', 0);
});

test('connections require verified eligible users and recent password confirmation', function () {
    $this->get($this->index)->assertRedirect(route('login'));
    $this->get(route('social.callback', 'google').'?code=secret')->assertRedirect(route('login'));
    $this->assertGuest();
    $this->actingAs($this->candidate)->get($this->index)->assertRedirect(route('password.confirm'));
    $this->postJson(route('security.connections.start', 'google'))->assertStatus(423);
    $this->actingAs(User::factory()->unverified()->create()->assignRole('candidate'))->get($this->index)->assertRedirect(route('verification.notice'));
    foreach ([$this->candidate, $this->employer] as $person) {
        ($this->enter)($person)->get(route('security.edit'))->assertSee('Connected accounts');
        $this->get($this->index)->assertOk()->assertSee('Connect Google')->assertSee('Connect LinkedIn')->assertSee('Connect Facebook');
    }
    $admin = User::factory()->create()->assignRole(['admin', 'employer']);
    ($this->enter)($admin)->get(route('security.edit'))->assertDontSee('Connected accounts');
    $this->candidate->forceFill(['status' => UserStatus::Suspended])->save();
    foreach ([$admin, User::factory()->create(), $this->candidate] as $person) {
        ($this->enter)($person)->get($this->index)->assertForbidden();
        $this->post(route('security.connections.start', 'google'))->assertForbidden();
    }
});

test('provider switches and credentials fail closed and calendar credentials never enable login', function () {
    config(['services.google.enabled' => false, 'services.linkedin-openid.client_secret' => '',
        'services.facebook.client_id' => '', 'services.calendars.google' => ['client_id' => 'calendar', 'client_secret' => 'secret']]);
    ($this->enter)($this->candidate)->get($this->index)->assertOk()->assertSee('No providers available yet');
    foreach (['google', 'facebook', 'linkedin', 'github', 'linkedin-openid'] as $provider) {
        $this->post(route('security.connections.start', $provider))->assertNotFound();
    }
});

test('real Socialite drivers stage only a minimal identity for explicit approval', function ($provider, $role) {
    $user = $this->{$role};
    ($this->enter)($user);
    $review = ($this->review)($provider);
    expect(ConnectedAccount::count())->toBe(0)
        ->and(json_encode(session()->all()))->not->toContain('one-time-code', 'access-test-only', 'refresh-test-only', 'Subject-AA', 'alex@example.org');
    $this->get($this->index)->assertOk()->assertSee('Confirm connection')->assertSee('a***@example.org')
        ->assertDontSee('Subject-AA')->assertDontSee('access-test-only');
    $this->post($this->confirm, $review + ['user_id' => $this->employer->id, 'provider' => 'invalid', 'subject_hash' => 'tampered'])
        ->assertSessionHasNoErrors()->assertRedirect($this->index);
    $account = $user->connectedAccounts()->sole();
    expect($account->provider->value)->toBe($provider)
        ->and($account->subject_hash)->toBe(hash('sha256', 'Subject-AA'))
        ->and($account->getRawOriginal('display_hint'))->not->toContain('example.org')
        ->and($account->toArray())->not->toHaveKeys(['subject_hash', 'display_hint'])
        ->and($user->notifications()->where('topic', 'security')->count())->toBe(1)
        ->and($user->fresh()->email)->toBe($user->email);
    $this->assertAuthenticatedAs($user);
    $this->post($this->confirm, $review)->assertSessionHasErrors('connection');
    $this->get($this->index)->assertSee('Disconnect '.SocialProvider::from($provider)->label());
    $this->assertDatabaseHas('social_provider_days', ['provider' => $provider, 'links' => 1, 'registrations' => 0, 'sign_ins' => 0]);
})->with([['google', 'candidate'], ['linkedin', 'employer'], ['facebook', 'candidate']]);

test('a provider email never selects a local account and a missing email does not prevent review', function () {
    ($this->enter)($this->candidate);
    $this->post($this->confirm, ($this->review)('google', 'Case-sensitive', $this->employer->email))->assertSessionHasNoErrors();
    $review = ($this->review)('linkedin', 'Case-sensitive', null);
    $this->get($this->index)->assertSee('Alex Taylor');
    $this->post($this->confirm, $review)->assertSessionHasNoErrors();
    expect($this->candidate->connectedAccounts()->count())->toBe(2)
        ->and($this->employer->connectedAccounts()->count())->toBe(0)
        ->and(User::count())->toBe(2);
    $this->post(route('security.connections.start', 'google'))->assertSessionHasErrors('connection');
    ($this->enter)($this->employer);
    SocialProviderStub::profile($this->http, 'Case-sensitive');
    $this->get(($this->start)())->assertSessionHasErrors('connection')->assertSessionMissing('social.review');
    $this->post($this->confirm, ($this->review)('google', 'case-sensitive'))->assertSessionHasNoErrors();
    expect($this->employer->connectedAccounts()->count())->toBe(1);
});

test('mismatched state, wrong provider, denial, timeout, replay and changed user never redeem a code', function () {
    ($this->enter)($this->candidate);
    SocialProviderStub::profile($this->http);
    $callback = ($this->start)();
    $this->get($callback.'wrong')->assertSessionHasErrors('connection');
    $this->get($callback)->assertSessionHasErrors('connection');
    $this->get(str_replace('/google/', '/facebook/', ($this->start)()))->assertSessionHasErrors('connection');
    $this->get(($this->start)().'&error=access_denied')->assertSessionHasErrors('connection');
    $callback = ($this->start)();
    $this->travel(11)->minutes();
    $this->get($callback)->assertSessionHasErrors('connection');
    $callback = ($this->start)();
    ($this->enter)($this->employer)->get($callback)->assertSessionHasErrors('connection')->assertSessionMissing('social.review');
    expect($this->http->count())->toBe(2)->and(ConnectedAccount::count())->toBe(0);
});

test('decline, expiry, changed users, stale confirmations and disabled providers discard pending connections', function () {
    ($this->enter)($this->candidate);
    $this->post($this->confirm, ['action' => 'cancel'] + ($this->review)())->assertSessionMissing('social.review');
    $review = ($this->review)();
    $this->travel(6)->minutes();
    $this->post($this->confirm, $review)->assertSessionHasErrors('connection');
    $review = ($this->review)();
    ($this->enter)($this->employer)->post($this->confirm, $review)->assertSessionHasErrors('connection');
    $review = ($this->review)();
    $this->post($this->confirm, ['nonce' => 'invalid'] + $review)->assertSessionHasErrors('connection');
    $review = ($this->review)();
    config(['services.google.enabled' => false]);
    $this->post($this->confirm, $review)->assertNotFound();
    expect(ConnectedAccount::count())->toBe(0);
});

test('a changed account security version invalidates both the authorization and the review', function () {
    ($this->enter)($this->candidate);
    $callback = ($this->start)();
    $this->candidate->increment('moderation_version');
    $this->get($callback)->assertSessionHasErrors('connection')->assertSessionMissing('social.review');
    $review = ($this->review)('google', 'subject', 'a@example.org');
    $this->get($this->index)->assertSee('***@example.org')->assertDontSee('a@example.org');
    $this->candidate->increment('moderation_version');
    $this->post($this->confirm, $review)->assertSessionHasErrors('connection');
    expect(ConnectedAccount::count())->toBe(0);
});

test('provider failures and missing subjects return a clean error without saving credentials', function () {
    ($this->enter)($this->candidate);
    $this->http->append(new Response(400, [], 'secret-provider-error'));
    $this->get(($this->start)())->assertSessionHasErrors('connection');
    $this->get($this->index)->assertDontSee('secret-provider-error');
    SocialProviderStub::profile($this->http, '');
    $this->get(($this->start)())->assertSessionHasErrors('connection')->assertSessionMissing('social.review');
    expect(ConnectedAccount::count())->toBe(0);
});

test('the database guards against a second owner confirming the same identity during review', function () {
    ($this->enter)($this->candidate);
    $review = ($this->review)();
    $this->employer->connectedAccounts()->forceCreate(['provider' => SocialProvider::Google, 'subject_hash' => hash('sha256', 'Subject-AA')]);
    $this->post($this->confirm, $review)->assertSessionHasErrors('connection');
    expect(ConnectedAccount::sole()->user_id)->toBe($this->employer->id);
});

test('only the owner can remove a connection even if disabled and deletion removes all remaining identities', function () {
    ($this->enter)($this->candidate);
    $this->post($this->confirm, ($this->review)())->assertSessionHasNoErrors();
    $url = route('security.connections.destroy', ConnectedAccount::sole());
    ($this->enter)($this->employer)->delete($url)->assertNotFound();
    config(['services.google.enabled' => false]);
    ($this->enter)($this->candidate)->get($this->index)->assertSee('Provider currently unavailable');
    $this->delete($url)->assertSessionHasNoErrors()->assertRedirect($this->index);
    expect(ConnectedAccount::count())->toBe(0)->and($this->candidate->notifications()->where('topic', 'security')->count())->toBe(2);
    $this->post($this->confirm, ($this->review)('linkedin'))->assertSessionHasNoErrors();
    $this->candidate->delete();
    expect(ConnectedAccount::count())->toBe(0);
});
