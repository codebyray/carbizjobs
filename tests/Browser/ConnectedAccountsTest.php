<?php

use App\Enums\SocialProvider;
use App\Models\User;

test('a candidate can review and disconnect an account on mobile after confirming their password', function () {
    config(['services.google.enabled' => true, 'services.google.client_id' => 'test', 'services.google.client_secret' => 'test']);
    $user = User::factory()->create()->assignRole('candidate');
    $user->connectedAccounts()->forceCreate([
        'provider' => SocialProvider::Google,
        'subject_hash' => hash('sha256', 'browser-test'),
        'display_hint' => 'a***@example.org',
    ]);
    $this->actingAs($user);

    visit('/settings/security')->on()->mobile()
        ->fill('password', 'password')->press('Confirm')
        ->click('Connected accounts')->assertSee('a***@example.org')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('[aria-label="Disconnect Google"]')->assertSeeIn('dialog[open]', 'Remove the Google connection')
        ->click('dialog[open] footer .primary')->assertSee('Google disconnected.')
        ->assertVisible('[aria-label="Connect Google"]')->assertNoJavaScriptErrors();

    expect($user->connectedAccounts()->exists())->toBeFalse();
});
