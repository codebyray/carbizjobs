<?php

use App\Models\EarlyAccessInvitation;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Notifications\EarlyAccessInvite;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Notification::fake();
    $settings = PlatformSetting::findOrFail(1);
    $settings->options = ['candidate_invite_only' => true, 'employer_invite_only' => true] + $settings->options;
    $settings->save();
});

test('mobile visitors can join the employer waitlist from the public site', function () {
    visit('/employers')->on()->mobile()
        ->click('.board-hero a[href*="early-access"]')
        ->assertPathIs('/early-access')
        ->assertRadioSelected('role', 'employer')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->type('email', 'shop@example.com')
        ->press('Request an invitation')
        ->assertSeeIn('.portal-toast', 'Thanks for your interest')
        ->assertNoJavaScriptErrors();

    expect(EarlyAccessInvitation::sole()->role)->toBe('employer');
    Notification::assertNothingSent();
});

test('staff can confirm a waitlist approval and issue a capped group link', function () {
    $this->actingAs(User::factory()->create()->assignRole('admin'));
    EarlyAccessInvitation::create(['email' => 'alex@example.com', 'role' => 'candidate']);
    visit(route('admin.early-access.index', absolute: false))->on()->mobile()
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('form[action$="/approve"] button')
        ->assertSeeIn('dialog[open]', 'alex@example.com')
        ->click('dialog[open] footer button.primary')
        ->assertSeeIn('.portal-toast', 'Invitation queued')
        ->click('input[value="link"]')
        ->assertVisible('input[name="max_uses"]')
        ->press('Create link')
        ->click('dialog[open] footer button.primary')
        ->assertVisible('input[readonly]')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertNoJavaScriptErrors();

    Notification::assertSentOnDemandOnce(EarlyAccessInvite::class);
    expect(EarlyAccessInvitation::whereNull('email')->sole()->max_uses)->toBe(10);
});

test('an email invitation opens the correct signup form and still requires verification', function () {
    $invitation = new EarlyAccessInvitation(['email' => 'alex@example.com', 'role' => 'candidate']);
    visit(route('invitations.open', $invitation->issue(7), absolute: false))
        ->assertPathIs('/register')
        ->assertValue('email', 'alex@example.com')
        ->assertScript('document.querySelector("input[name=email]").readOnly')
        ->type('name', 'Alex Rivera')
        ->type('password', 'CandidatePass123!')
        ->type('password_confirmation', 'CandidatePass123!')
        ->click('[data-test="register-user-button"]')
        ->assertSee('Resend verification email')
        ->assertNoJavaScriptErrors();

    expect($invitation->refresh()->uses)->toBe(1);
});

test('an administrator can review the email recipient before sending a personal invitation', function () {
    $this->actingAs(User::factory()->create()->assignRole('admin'));
    $page = visit(route('admin.early-access.index', absolute: false))
        ->type('email', 'alex@example.com')
        ->press('Send invitation')
        ->assertSeeIn('dialog[open]', 'alex@example.com');

    Notification::assertNothingSent();
    $page->click('dialog[open] footer button.primary')
        ->assertSeeIn('.portal-toast', 'Invitation queued')
        ->assertSee('alex@example.com')
        ->assertNoJavaScriptErrors();
    Notification::assertSentOnDemand(EarlyAccessInvite::class, fn ($invite, $channels, $recipient) => $recipient->routes['mail'] === 'alex@example.com');
});
