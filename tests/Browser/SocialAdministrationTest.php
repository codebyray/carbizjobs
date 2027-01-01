<?php

use App\Models\PlatformSetting;
use App\Models\User;
use Tests\SocialProviderStub;

test('staff policies are confirmed independently of member sign-in on mobile', function () {
    SocialProviderStub::configure();
    $this->actingAs(User::factory()->create()->assignRole('admin'));
    visit(route('admin.platform.social', absolute: false))->on()->mobile()
        ->assertSee('Administrators and staff')
        ->select('#staff-policy-linkedin', 'enabled')->press('Save LinkedIn staff policy')
        ->assertSeeIn('#admin-confirm-subject', 'Change LinkedIn staff access from Paused to Enabled')
        ->click('.account-dialog[aria-labelledby=admin-confirm-title] footer .primary')
        ->assertSee('LinkedIn staff policy saved.')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertNoJavaScriptErrors();
    expect(PlatformSetting::find(1)->options)->toMatchArray([
        'staff_social_linkedin' => 'enabled', 'social_linkedin' => 'enabled', 'staff_social_google' => 'paused',
    ]);
});

test('mobile administrators can confirm a provider change and explore the social report', function () {
    SocialProviderStub::configure();
    $this->actingAs(User::factory()->create()->assignRole('admin'));
    $page = visit(route('admin.platform.edit', absolute: false))->on()->mobile()
        ->click('Social sign-in providers')->assertSee('Google policy')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->select('#policy-google', 'login')->press('Save Google policy')
        ->assertSeeIn('#admin-confirm-subject', 'Change Google from Enabled to Sign-in only')
        ->click('.account-dialog[aria-labelledby=admin-confirm-title] footer [autofocus]');
    expect(PlatformSetting::find(1)->revision)->toBe(1);
    $page->press('Save Google policy')
        ->click('.account-dialog[aria-labelledby=admin-confirm-title] footer .primary')
        ->assertSee('Google policy saved.')->assertNoJavaScriptErrors()
        ->click('Adoption analytics')->assertSee('Activity by provider')
        ->click('.analytics-period a[href*="days=7"]')->assertSee('Compared with the prior 7 days')
        ->click('.growth-choices button:last-child')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertNoJavaScriptErrors();
    expect(PlatformSetting::find(1)->options['social_google'])->toBe('login');
});
