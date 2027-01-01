<?php

use App\Models\PlatformSetting;
use App\Models\User;

test('administrators review pending edits across sections before saving them together', function () {
    $this->actingAs(User::factory()->create()->assignRole('admin'));
    $page = visit(route('admin.platform.edit', absolute: false))
        ->assertVisible('input[name=listing_days]')

        ->assertSee('No unsaved changes')
        ->fill('listing_days', '45')
        ->click('a[href="#subscription-plans"]')
        ->assertScript('getComputedStyle(document.querySelector("[name=enforce_plans][type=checkbox]")).backgroundColor', 'rgb(209, 213, 219)')
        ->click('[name=enforce_plans][type=checkbox]')
        ->assertScript('getComputedStyle(document.querySelector("[name=enforce_plans][type=checkbox]")).backgroundColor', 'rgb(7, 111, 199)')
        ->assertSee('2 unsaved changes')
        ->press('Save changes')
        ->assertSeeIn('.account-dialog .access-changes', '30 → 45')
        ->assertSeeIn('.account-dialog .access-changes', 'Off → On')
        ->click('.account-dialog footer [autofocus]');
    expect(PlatformSetting::find(1)->revision)->toBe(1);
    $page->press('Save changes')->click('.account-dialog footer .primary')
        ->assertSee('Platform settings saved.')
        ->assertVisible('[name=enforce_plans][type=checkbox]')
        ->assertSee('No unsaved changes')->assertNoJavaScriptErrors();
    expect(PlatformSetting::find(1)->options)->toMatchArray(['listing_days' => 45, 'enforce_plans' => true]);
});

test('mobile administrators can open linked sections and correct invalid fields in another section', function () {
    $this->actingAs(User::factory()->create()->assignRole('admin'));
    visit(route('admin.referrals.index', absolute: false))->on()->mobile()
        ->click('Referral settings')
        ->assertVisible('select[name=referral_type]')
        ->select('.settings-picker select', 'founding-employers')
        ->assertVisible('input[name=founding_limit]')
        ->select('.settings-picker select', 'listings')

        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->fill('listing_days', '5')
        ->select('.settings-picker select', 'registration')
        ->press('Save changes')->click('.account-dialog footer .primary')
        ->assertVisible('input[name=highlighted_days]')
        ->assertAttribute('input[name=featured_days]', 'aria-invalid', 'true')->assertValue('input[name=listing_days]', '5')
        ->assertNoJavaScriptErrors();
    expect(PlatformSetting::find(1)->revision)->toBe(1);
});

test('plan and registration shortcuts open the relevant controls and hidden required fields stay reachable', function () {
    $this->actingAs(User::factory()->create()->assignRole('admin'));
    visit(route('admin.plans.index', absolute: false))->click('a[href$="#subscription-plans"]')
        ->assertVisible('input[name=enforce_plans][type=checkbox]')
        ->click('a[href="#listings"]')->fill('listing_days', '')
        ->click('a[href="#contact"]')->press('Save changes')
        ->assertVisible('input[name=listing_days]')
        ->assertScript('document.activeElement.name === "listing_days"')
        ->assertNoJavaScriptErrors();
    visit(route('admin.early-access.index', absolute: false))->click('a[href$="#registration"]')
        ->assertVisible('input[name=candidate_invite_only][type=checkbox]')
        ->assertNoJavaScriptErrors();
});
