<?php

use App\Models\User;
use App\Notifications\ConfirmAccountAccess;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Notification;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\GoogleProvider;
use Tests\SocialProviderStub;

beforeEach(function () {
    Notification::fake();
    SocialProviderStub::profile(SocialProviderStub::configure());

    // Keep the browser on the local test host and exercise real Socialite state and token exchange.
    Socialite::extend('google', function ($app) {
        return new class($app['request'], 'test', 'test', route('social.callback', 'google'), config('services.google.guzzle')) extends GoogleProvider
        {
            protected function getAuthUrl($state)
            {
                return route('social.callback', ['google', 'state' => $state, 'code' => 'browser-test']);
            }
        };
    });
});

test('mobile social registration previews profile details and preserves the employer choice', function () {
    config(['services.emailoctopus.api_key' => 'test-only', 'services.emailoctopus.list_id' => '4dad1234-e49a-443f-968e-c549ac41fffe']);
    visit('/register?role=employer')->on()->mobile()
        ->assertSee('LinkedIn')->assertSee('Facebook')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->press('Google')->assertSee('Finish signing up')
        ->assertNotChecked('newsletter')
        ->assertValue('input[name="email"]', 'alex@example.org')
        ->assertValue('input[name="name"]', 'Alex Taylor')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->press('Create account with Google')->assertSee('Resend verification email')
        ->assertNoJavaScriptErrors();

    expect(User::sole()->hasPassword())->toBeFalse()
        ->and(User::sole()->hasRole('employer'))->toBeTrue()
        ->and(User::sole()->connectedAccounts()->count())->toBe(1);
});

test('a mobile member can recover without the provider and sign in with the new password', function () {
    config(['services.google.enabled' => false]);
    $user = User::factory()->create(['name' => 'Jamie Candidate', 'password' => null])->assignRole('candidate');
    $user->connectedAccounts()->forceCreate(['provider' => 'google', 'subject_hash' => hash('sha256', 'lost')]);

    $page = visit('/login')->on()->mobile()->click('Recover by email')
        ->assertSee('Recover your account')->fill('email', $user->email)->press('Send recovery link')
        ->assertSee('If an account matches');
    $notification = Notification::sent($user, ResetPassword::class)->sole();
    $page->navigate($notification->toMail($user)->actionUrl)
        ->assertValue('input[name="email"]', $user->email)
        ->fill('password', 'BackupPass123!')->fill('password_confirmation', 'BackupPass123!')
        ->check('disconnect_providers')->click('[data-test="reset-password-button"]')
        ->assertPathIs('/login')->fill('email', $user->email)->fill('password', 'BackupPass123!')
        ->click('[data-test="login-button"]')->assertSee('Welcome, Jamie')->assertNoJavaScriptErrors();
    expect($user->connectedAccounts()->count())->toBe(0);
});

test('mobile social sign-in reaches the connected member dashboard', function () {
    $user = User::factory()->create(['name' => 'Casey Candidate', 'password' => null])->assignRole('candidate');
    $user->connectedAccounts()->forceCreate(['provider' => 'google', 'subject_hash' => hash('sha256', 'Subject-AA')]);

    $page = visit('/login')->on()->mobile()->assertSee('Recover by email')->assertSee('Sign in with')->assertSee('LinkedIn')->assertSee('Facebook')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->press('Google')->assertPathIs('/dashboard')->assertSee('Welcome, Casey')
        ->navigate('/settings/connected-accounts')->press('Email me a code')->assertSee('Email code');

    $code = Notification::sent($user, ConfirmAccountAccess::class)->sole()->code;
    $page->fill('confirmation_code', $code)->press('Confirm code')
        ->assertSee('Only sign-in method')->assertMissing('[aria-label="Disconnect Google"]')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('add a password')->assertSee('Add a backup password')
        ->fill('input[name="password"]', 'BackupPass123!')
        ->fill('input[name="password_confirmation"]', 'BackupPass123!')
        ->press('Add password')->assertSee('Update password')
        ->click('Connected accounts')->click('[aria-label="Disconnect Google"]')
        ->assertSeeIn('dialog[open]', 'Remove the Google connection')
        ->click('dialog[open] footer .primary')->assertSee('Google disconnected.')
        ->assertNoJavaScriptErrors();
    expect($user->refresh()->hasPassword())->toBeTrue();
});
