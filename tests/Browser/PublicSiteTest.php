<?php

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Notification;

test('mobile visitors can expand the department menu and reach a filtered job board', function () {
    visit('/')->on()->mobile()
        ->assertScript('getComputedStyle(document.querySelector(".board-hero")).backgroundImage.includes("automotive.webp")')
        ->assertScript('document.querySelector(".board-header .mobile-only svg").getBoundingClientRect().width <= 32')
        ->assertVisible('button[aria-label="Toggle navigation"]')
        ->click('button[aria-label="Toggle navigation"]')
        ->assertVisible('nav[aria-label="Main"]')
        ->click('.board-header nav button')
        ->click('.department-menu a[href$="/jobs/department/sales"]')
        ->assertPathIs('/jobs/department/sales')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertNoJavaScriptErrors();
});

test('desktop visitors can compare annual prices and open employer registration', function () {
    visit('/pricing')
        ->assertVisible('.pricing-card:nth-child(2) .pricing-month')
        ->click('.pricing-period label:has(input[value="year"])')
        ->assertSeeIn('.pricing-card:nth-child(2) .pricing-year', '$290')
        ->assertMissing('.pricing-card:nth-child(2) .pricing-month')
        ->click('.pricing-free a.board-button')
        ->assertPathIs('/register')
        ->assertRadioSelected('role', 'employer')
        ->assertNoJavaScriptErrors();
});

test('a new candidate can register and reach email verification', function () {
    Notification::fake();
    visit('/register')
        ->click('label:has(input[value="candidate"])')
        ->type('name', 'Alex Rivera')
        ->type('email', 'alex@example.com')
        ->type('password', 'CandidatePass123!')
        ->type('password_confirmation', 'CandidatePass123!')
        ->click('[data-test="register-user-button"]')
        ->assertSee('Resend verification email')
        ->assertNoJavaScriptErrors();

    $candidate = User::sole();
    expect($candidate->getRoleNames()->all())->toBe(['candidate'])
        ->and($candidate->hasVerifiedEmail())->toBeFalse();
    Notification::assertSentTo($candidate, VerifyEmail::class);
});
