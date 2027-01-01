<?php

use App\Models\Employer;
use App\Models\ReferralLink;
use App\Models\User;

test('a candidate can create and copy a private referral link on mobile', function () {
    $this->actingAs(User::factory()->create()->assignRole('candidate'));
    visit('/referrals')->on()->mobile()
        ->assertSee('Invite a job seeker')
        ->press('Create referral link')
        ->assertSeeIn('.portal-toast', 'Your referral link is ready')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->press('Copy link')
        ->assertScript('document.querySelector("input[readonly]").value.includes("/refer/")')
        ->assertNoJavaScriptErrors();

    expect(ReferralLink::sole()->role)->toBe('candidate');
});

test('an employer referral leads to the right account choice without exposing the company', function () {
    $owner = User::factory()->create()->assignRole('employer');
    $company = Employer::factory()->active()->for($owner)->create();
    config(['services.emailoctopus.api_key' => 'test-only', 'services.emailoctopus.list_id' => '4dad1234-e49a-443f-968e-c549ac41fffe']);
    $link = ReferralLink::issue($owner, $company);
    visit('/refer/'.$link->code)->on()->mobile()
        ->assertPathIs('/register')
        ->assertChecked('input[type=radio][name=role][value=employer]')
        ->assertNotChecked('newsletter')
        ->assertSee('Join without referral credit')
        ->assertDontSee($owner->email)
        ->assertDontSee($company->name)
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertNoJavaScriptErrors();
});
