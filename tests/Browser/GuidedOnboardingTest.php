<?php

use App\Models\Employer;
use App\Models\JobListing;
use App\Models\User;

test('mobile candidates can replay the tour, restore a dismissed guide and jump to the next field', function () {
    $this->actingAs(User::factory()->create()->assignRole('candidate'));

    visit('/dashboard')->on()->mobile()
        ->click('Welcome tour')
        ->assertSeeIn('dialog[open]', 'Start with a private profile')
        ->click('dialog[open] .primary')
        ->assertSeeIn('dialog[open]', 'Find jobs worth saving')
        ->click('Back')
        ->assertSeeIn('dialog[open]', 'Start with a private profile')
        ->click('[aria-label="Close welcome tour"]')
        ->click('Welcome tour')
        ->click('dialog[open] .primary')
        ->click('dialog[open] .primary')
        ->assertSeeIn('dialog[open]', 'Keep track of applications')
        ->click('Finish')
        ->assertMissing('dialog[open]')
        ->click('Hide guide')
        ->assertSeeIn('.portal-toast', 'Setup guide hidden')
        ->click('Show setup guide')
        ->click('.setup-next a.primary')
        ->assertPathIs('/professional-profile')
        ->assertScript('location.hash === "#setup-identity"')
        ->assertNoJavaScriptErrors();
});

test('employers can check the draft and open the correct step in the job editor', function () {
    $owner = User::factory()->create()->assignRole('employer');
    $company = Employer::factory()->active()->for($owner)->create();
    JobListing::factory()->for($company)->remote()->create();
    $this->actingAs($owner);

    visit('/dashboard')
        ->click('Welcome tour')
        ->assertSeeIn('dialog[open]', 'Set up your company')
        ->click('[aria-label="Close welcome tour"]')
        ->click('#listing-checklist summary')
        ->click('#listing-checklist a[href$="#pay"]')
        ->assertScript('location.hash === "#pay"')
        ->assertVisible('section#pay')
        ->assertNoJavaScriptErrors();
});
