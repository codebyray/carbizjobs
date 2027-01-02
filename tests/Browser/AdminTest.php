<?php

use App\Enums\ListingStatus;
use App\Models\JobListing;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Notification;

test('launch checks and next steps fit the mobile administrator dashboard', function () {
    $this->actingAs(User::factory()->create()->assignRole('admin'));
    visit(route('admin.launch', absolute: false))->on()->mobile()
        ->assertSee('Soft launch controls')
        ->assertSee('Launch blockers')
        ->assertSee('Before opening registration')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('.em-heading a[href*="analytics/health"]')
        ->assertSee('Platform health')
        ->assertNoJavaScriptErrors();
});

test('admins can compare launch periods from the mobile analytics navigation', function () {
    $this->actingAs(User::factory()->create()->assignRole('admin'));
    visit(route('admin.analytics', absolute: false))->on()->mobile()
        ->click('.report-tabs summary')
        ->click('.report-options a[href*="analytics/launch"]')
        ->assertSee('Launch analytics')
        ->assertSee('Invitations and registration')
        ->click('.analytics-period a[href*="days=90"]')
        ->assertSee('Compared with the prior 90 days')
        ->assertSee('Day 30 return')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertNoJavaScriptErrors();
});

test('admins must confirm a password reset before a link is sent', function () {
    Notification::fake();
    $admin = User::factory()->create()->assignRole('admin');
    $account = User::factory()->create()->assignRole('candidate');
    $this->actingAs($admin);

    $page = visit(route('admin.users.show', $account, absolute: false))
        ->click('#account-password-reset')
        ->assertSeeIn('#confirm-password-reset', $account->email)
        ->click('#confirm-password-reset footer button[type="button"]')
        ->assertMissing('#confirm-password-reset');

    Notification::assertNothingSent();

    $page->click('#account-password-reset')
        ->click('#confirm-password-reset button[type="submit"]')
        ->assertSeeIn('.portal-toast', 'Password reset link sent to the account address.')
        ->refresh()
        ->assertMissing('.portal-toast')
        ->click('#account-password-reset')
        ->click('#confirm-password-reset button[type="submit"]')
        ->assertSeeIn('.portal-toast.is-error', 'Wait a minute')
        ->refresh()
        ->assertMissing('.portal-toast')
        ->assertNoJavaScriptErrors();

    Notification::assertSentToTimes($account, ResetPassword::class, 1);
});

test('an admin can confirm publication of a pending free listing', function () {
    $this->actingAs(User::factory()->create()->assignRole('admin'));
    $job = JobListing::factory()->remote()->create([
        'status' => ListingStatus::Pending,
        'submitted_at' => now(),
    ]);

    visit(route('admin.listings.show', $job, absolute: false))
        ->click('form:has(input[value="publish"]) button')
        ->assertSeeIn('#admin-confirm-subject', $job->title)
        ->click('dialog[open] footer button.primary')
        ->assertSeeIn('.portal-toast', 'Job published.')
        ->assertNoJavaScriptErrors();

    expect($job->refresh()->status)->toBe(ListingStatus::Published)
        ->and(JobListing::visible()->whereKey($job->id)->exists())->toBeTrue();
});
