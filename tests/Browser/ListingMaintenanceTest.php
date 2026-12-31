<?php

use App\Enums\ListingStatus;
use App\Models\Employer;
use App\Models\JobListing;
use App\Models\User;

test('employers can review only eligible selections on mobile, then control renewal from a preview', function () {
    $owner = User::factory()->create()->assignRole('employer');
    $company = Employer::factory()->active()->for($owner)->create(['name' => 'Summit Motors']);
    $jobs = JobListing::factory()->for($company)->remote();
    $a = $jobs->published()->create(['title' => 'Service Manager']);
    $b = $jobs->published()->create(['title' => 'Parts Advisor']);
    $jobs->create(['title' => 'Draft Mechanic']);
    $this->actingAs($owner);
    visit('/jobs/health')->on()->mobile()
        ->assertSee('Listing health')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->select('operation', 'enable')
        ->check('#select-eligible')
        ->assertSeeIn('[data-listings] button', 'Enable auto-renewal (2)')
        ->click('[data-listings] button')
        ->assertSeeIn('dialog[open]', 'Service Manager')
        ->assertSeeIn('dialog[open]', 'Parts Advisor')
        ->press('Cancel')
        ->assertSeeIn('[data-listings] button', 'Enable auto-renewal (2)')
        ->click('[data-listings] button')
        ->click('dialog[open] footer .primary')
        ->assertSeeIn('.portal-toast', 'Auto-renewal enabled for 2 listings')
        ->assertNoJavaScriptErrors()
        ->click('Service Manager')
        ->press('Disable auto-renewal')
        ->assertSeeIn('dialog[open]', 'Stop future renewal requests')
        ->click('dialog[open] footer .primary')
        ->assertSeeIn('.portal-toast', 'Auto-renewal disabled for 1 listing')
        ->assertNoJavaScriptErrors();

    expect($a->fresh()->auto_renew)->toBeFalse()->and($b->fresh()->auto_renew)->toBeTrue();
});

test('changing a bulk operation clears the previous selection before a closure', function () {
    $owner = User::factory()->create()->assignRole('employer');
    $company = Employer::factory()->active()->for($owner)->create();
    $jobs = JobListing::factory()->for($company)->remote()->published();
    $a = $jobs->create(['title' => 'Service Manager']);
    $b = $jobs->create(['title' => 'Parts Advisor']);
    $this->actingAs($owner);
    visit('/jobs/health')
        ->select('operation', 'confirm')
        ->check('#select-eligible')
        ->select('operation', 'close')
        ->assertScript("document.querySelector('[data-listings] button').disabled")
        ->check('input[data-listing][value="'.$a->id.'"]')
        ->assertSeeIn('[data-listings] button', 'Close listings (1)')
        ->click('[data-listings] button')
        ->assertSeeIn('dialog[open]', 'Service Manager')
        ->click('dialog[open] footer .primary')
        ->assertSeeIn('.portal-toast', '1 listing closed')
        ->select('filter', 'archived')
        ->press('Filter')
        ->assertSee('Service Manager')
        ->assertDontSee('Parts Advisor')
        ->assertNoJavaScriptErrors();

    expect($b->fresh()->status)->toBe(ListingStatus::Published);
});
