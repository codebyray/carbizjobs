<?php

use App\Models\MarketingCampaign;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

test('admins can generate, copy and pause campaign links on mobile', function () {
    $this->actingAs(User::factory()->create()->assignRole('admin'));
    visit(route('admin.analytics', absolute: false))->on()->mobile()
        ->click('.report-tabs summary')
        ->click('.report-options a[href*="analytics/campaigns"]')
        ->fill('name', 'Spring hiring')
        ->fill('slug', 'spring-hiring')
        ->press('Create campaign')
        ->assertSee('Generate a UTM link')
        ->fill('source', 'linkedin')
        ->fill('medium', 'social')
        ->press('Generate link')
        ->assertSee('Copy link')
        ->assertScript('document.querySelector("input[readonly]").value.includes("utm_campaign=spring-hiring")')
        ->press('Copy link')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->press('Pause campaign')
        ->assertSee('Existing links will still open')
        ->click('dialog[open] footer .primary')
        ->assertSee('Resume campaign')
        ->assertDontSee('Generate link')
        ->assertNoJavaScriptErrors();
});

test('a guest entering from a pricing campaign is attributed through employer registration', function () {
    Notification::fake();
    $campaign = MarketingCampaign::create(['name' => 'Shop owners', 'slug' => 'shops']);
    $link = $campaign->links()->create(['destination' => 'pricing', 'source' => 'linkedin', 'medium' => 'social']);
    visit('/pricing?utm_campaign=shops&utm_source=linkedin&utm_medium=social')
        ->click('.pricing-free a.board-button')
        ->assertChecked('input[type="radio"][name="role"][value="employer"]')
        ->type('name', 'Shop Owner')
        ->type('email', 'shop@example.org')
        ->type('password', 'EmployerPass123!')
        ->type('password_confirmation', 'EmployerPass123!')
        ->click('[data-test="register-user-button"]')
        ->assertSee('Resend verification email')
        ->assertNoJavaScriptErrors();

    $visit = DB::table('marketing_visits')->sole();
    expect($visit->campaign_link_id)->toBe($link->id)
        ->and($visit->role)->toBe('employer')
        ->and($visit->user_id)->toBe(User::sole()->id);
});
