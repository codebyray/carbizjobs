<?php

use App\Enums\SocialProvider;
use App\Models\AdminAuditEvent;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Services\SocialAnalytics;
use Database\Seeders\RolesAndPermissionsSeeder;
use Tests\SocialProviderStub;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    SocialProviderStub::configure();
    $this->admin = User::factory()->create()->assignRole('admin');
    $this->policy = route('admin.platform.social');
    $this->update = route('admin.platform.social.update', 'google');
    $this->report = route('admin.analytics.social');
    $this->connect = fn ($member, $provider) => $member->connectedAccounts()->forceCreate([
        'provider' => $provider, 'subject_hash' => hash('sha256', $member->email), 'display_hint' => 'private-hint',
    ]);
});

test('only settings managers control providers and only reporting staff see aggregate activity', function () {
    $this->get($this->policy)->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create()->assignRole('employer'))->get($this->policy)->assertForbidden();
    $this->get($this->report)->assertForbidden();
    $analyst = User::factory()->create()->givePermissionTo(['admin.access', 'reports.view']);
    $this->actingAs($analyst)->get($this->report)->assertOk()->assertDontSee('Manage providers');
    $this->get($this->policy)->assertForbidden();
    $this->put($this->update, ['mode' => 'paused', 'revision' => 1])->assertForbidden();
    $manager = User::factory()->create()->givePermissionTo(['admin.access', 'settings.manage']);
    $this->actingAs($manager)->get($this->policy)->assertOk()->assertDontSee('Adoption analytics');
    $this->get($this->report)->assertForbidden();
    $this->put($this->update, ['mode' => 'login', 'revision' => 1])->assertRedirect($this->policy);
});

test('environment switches and missing credentials override admin policy without exposing secrets', function () {
    config(['services.google.enabled' => false, 'services.linkedin-openid.client_secret' => null]);
    $this->actingAs($this->admin)->get($this->policy)->assertOk()->assertSee('Off in environment')
        ->assertSee('Missing credentials')->assertSee('LinkedIn')->assertSee('Facebook')
        ->assertSee(route('social.callback', 'google'))->assertDontSee('client-secret')->assertDontSee('test-google');
    $this->put($this->update, ['mode' => 'enabled', 'revision' => 1, 'client_secret' => 'ignore'])->assertSessionHasNoErrors();
    expect(SocialProvider::Google->available())->toBeFalse()
        ->and(SocialProvider::LinkedIn->available())->toBeFalse()
        ->and(SocialProvider::Facebook->available())->toBeTrue()
        ->and(PlatformSetting::find(1)->options)->not->toHaveKey('client_secret');
});

test('provider changes validate the revision and audit only real policy changes', function () {
    $this->actingAs($this->admin)->put(route('admin.platform.social.update', 'unknown'), [])->assertNotFound();
    $this->put($this->update, ['mode' => 'override', 'revision' => 1])->assertSessionHasErrors('mode');
    $this->put($this->update, ['mode' => 'paused', 'revision' => 1, 'client_secret' => 'ignore', 'posting' => 0])
        ->assertRedirect($this->policy)->assertSessionHas('notice');
    $this->put($this->update, ['mode' => 'enabled', 'revision' => 1])->assertSessionHasErrors('revision');
    $this->put($this->update, ['mode' => 'paused', 'revision' => 2])->assertSessionHasNoErrors();
    $event = AdminAuditEvent::where('action', 'social-provider')->sole();
    expect($event->change_set)->toBe(['social_google' => ['enabled', 'paused']])
        ->and($event->actor_id)->toBe($this->admin->id)
        ->and(PlatformSetting::find(1)->options)->not->toHaveKey('client_secret')
        ->and(PlatformSetting::option('posting'))->toBeTrue()
        ->and(SocialProvider::Google->available())->toBeFalse()
        ->and(SocialProvider::Facebook->available())->toBeTrue();
    $this->get(route('admin.audit.show', $event))->assertOk()->assertSee('Social sign-in provider updated')->assertSee($this->policy);
    $this->put($this->update, ['mode' => 'enabled', 'revision' => 2])->assertSessionHasNoErrors();
    expect(SocialProvider::Google->available())->toBeTrue();
});

test('a pause cannot strand passwordless accounts even with a disabled backup', function () {
    $candidate = User::factory()->unverified()->create(['password' => null])->assignRole('candidate');
    ($this->connect)($candidate, 'google');
    ($this->connect)($candidate, 'facebook');
    config(['services.facebook.enabled' => false]);
    $this->actingAs($this->admin)->get($this->policy)->assertSee('Some members rely on Google alone')
        ->assertDontSee($candidate->email)->assertDontSee('private-hint');
    $this->put($this->update, ['mode' => 'paused', 'revision' => 1])->assertSessionHasErrors('mode');
    $this->put($this->update, ['mode' => 'login', 'revision' => 1])->assertSessionHasNoErrors();
    config(['services.facebook.enabled' => true]);
    $this->put($this->update, ['mode' => 'paused', 'revision' => 2])->assertSessionHasNoErrors();
    $this->put(route('admin.platform.social.update', 'facebook'), ['mode' => 'paused', 'revision' => 3])->assertSessionHasErrors('mode');
    expect($candidate->connectedAccounts()->count())->toBe(2);
});

test('trends compare UTC windows and the current snapshot counts each member once', function () {
    $member = User::factory()->create(['password' => null])->assignRole('candidate');
    User::factory()->create()->assignRole('candidate');
    User::factory()->unverified()->create()->assignRole('candidate');
    foreach (SocialProvider::cases() as $provider) {
        ($this->connect)($member, $provider->value);
    }
    ($this->connect)(User::factory()->create()->assignRole('employer'), 'google');
    $this->travel(-7)->days();
    SocialAnalytics::signedIn(SocialProvider::Google);
    $this->travelBack();
    SocialAnalytics::signedIn(SocialProvider::LinkedIn);
    SocialAnalytics::signedIn(SocialProvider::LinkedIn);
    SocialAnalytics::registered(SocialProvider::Facebook, true);
    SocialAnalytics::linked(SocialProvider::Google);

    $this->actingAs($this->admin)->get($this->report.'?days=8')->assertSessionHasErrors('days');
    $report = $this->get($this->report.'?days=7')->assertOk()->assertSee('Manage providers')
        ->assertDontSee('private-hint')->assertDontSee($member->email)->assertDontSee(hash('sha256', $member->email));
    expect($report->viewData('series')['sign_ins'])->toMatchArray(['total' => 2, 'previous' => 1])
        ->and($report->viewData('providers')['linkedin']['sign_ins'])->toBe(2)
        ->and($report->viewData('providers')['facebook'])->toMatchArray(['passwordless' => 1, 'registrations' => 1, 'links' => 0])
        ->and($report->viewData('providers')['google']['links'])->toBe(1)
        ->and($report->viewData('connections')['google'])->toBe(2)
        ->and((array) $report->viewData('adoption')['candidate'])->toBe(['total' => 2, 'linked' => 1])
        ->and((array) $report->viewData('adoption')['employer'])->toBe(['total' => 1, 'linked' => 1])
        ->and((array) $report->viewData('members'))->toMatchArray(['linked' => 2, 'passwordless' => 1, 'multiple' => 1]);
    expect($this->get($this->report.'?days=90')->viewData('series')['sign_ins']['total'])->toBe(3);
});
