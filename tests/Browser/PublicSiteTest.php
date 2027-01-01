<?php

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Notification;

test('mobile visitors can expand the department menu and reach a filtered job board', function () {
    $page = visit('/')->on()->mobile()
        ->assertScript('getComputedStyle(document.querySelector(".board-hero")).backgroundImage.includes("automotive.webp")')
        ->assertScript('document.querySelector(".board-header .mobile-only svg").getBoundingClientRect().width <= 32')
        ->assertVisible('button[aria-label="Toggle navigation"]')
        ->assertAttribute('button[aria-label="Toggle navigation"]', 'aria-expanded', 'false');
    $page->script('window.scrollTo(0, 180)');
    $page->assertScript('window.scrollY > 48 && document.querySelector(".board-header").getBoundingClientRect().top === 0')
        ->assertVisible('.board-header.is-compact')
        ->click('button[aria-label="Toggle navigation"]')
        ->assertVisible('nav[aria-label="Main"]')
        ->assertVisible('.menu-post')
        ->click('[aria-controls="department-menu"]')
        ->assertSeeIn('.department-all .department-count', '0')
        ->assertScript('document.querySelector("#public-navigation").scrollWidth <= document.querySelector("#public-navigation").clientWidth')
        ->click('.department-menu a[href$="/jobs/department/sales"]')
        ->assertPathIs('/jobs/department/sales')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertNoJavaScriptErrors();
});

test('desktop visitors can use the compact public header and return to the full board', function () {
    $page = visit('/jobs/department/sales')->assertAttribute('[aria-controls="department-menu"]', 'aria-expanded', 'false');
    $heading = $page->script('document.querySelector(".all-heading").getBoundingClientRect().top');
    $page->script('window.scrollTo(0, 300)');
    $page->assertScript('window.scrollY > 48 && document.querySelector(".board-header").getBoundingClientRect().top === 0')
        ->assertScript('document.querySelector(".board-header").offsetHeight === parseInt(getComputedStyle(document.documentElement).getPropertyValue("--nav-compact"))')
        ->assertScript('Math.abs(document.querySelector(".all-heading").getBoundingClientRect().top + window.scrollY - '.$heading.') < 1')
        ->click('[aria-controls="department-menu"]')
        ->assertVisible('.department-all')
        ->click('.department-all')
        ->assertPathIs('/jobs')
        ->assertNoJavaScriptErrors();
});

test('the signed-in public header fits the posting action and groups employer resources', function () {
    $this->actingAs(User::factory()->create()->assignRole('employer'));
    $page = visit('/')->assertSeeIn('.board-actions', 'Dashboard');
    foreach ([1920, 1281, 1161, 1101, 1061, 991] as $width) {
        $page->resize($width, 850)
            ->assertScript('getComputedStyle(document.querySelector(".menu-post")).display === "none"')
            ->assertScript('document.querySelector(".board-nav").scrollWidth <= document.querySelector(".board-nav").clientWidth')
            ->assertScript('document.querySelector(".board-actions .board-button").offsetHeight <= 45');
    }
    $page->resize(1600, 900)
        ->click('[aria-controls="employer-menu"]')->assertVisible('#employer-menu')
        ->assertSeeIn('#employer-menu', 'Employer Overview')
        ->assertSeeIn('#employer-menu', 'Find Candidates')
        ->assertSeeIn('#employer-menu', 'Plans & Pricing')
        ->click('[aria-controls="department-menu"]')->assertVisible('#department-menu')
        ->assertScript('getComputedStyle(document.querySelector("#employer-menu")).display === "none"')
        ->click('[aria-controls="employer-menu"]')
        ->click('#employer-menu a[href$="/pricing"]')->assertPathIs('/pricing')->assertNoJavaScriptErrors();
});

test('selecting a category on the board updates the path and preserves other filters when cleared', function () {
    visit('/jobs?type=full-time')
        ->click('[aria-controls="choices-category"]')
        ->fill('#choices-category input[type=search]', 'Sales Management')
        ->click('#choices-category label[data-code="sales-management"]')
        ->click('#choices-category .board-button')
        ->assertPathIs('/jobs/category/sales-management')
        ->assertQueryStringMissing('category')
        ->assertQueryStringHas('type', 'full-time')
        ->assertSeeIn('.all-heading h1', 'Sales Management jobs')
        ->assertSeeIn('.board-breadcrumbs', 'Sales Management')
        ->click('button[aria-label="Remove Sales Management"]')
        ->assertPathIs('/jobs')
        ->assertQueryStringHas('type', 'full-time')
        ->assertQueryStringMissing('category')
        ->assertNoJavaScriptErrors();
});

test('a mobile homepage category selection opens the same interactive category board', function () {
    visit('/')->on()->mobile()
        ->click('[aria-controls="choices-category"]')
        ->click('#choices-category label[data-code="automotive-technician"]')
        ->click('#choices-category .board-button')
        ->assertPathIs('/jobs/category/automotive-technician')
        ->assertQueryStringMissing('category')
        ->assertSeeIn('.all-heading h1', 'Automotive Technician jobs')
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
        ->assertChecked('input[type="radio"][name="role"][value="employer"]')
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
