<?php

use App\Models\Employer;
use App\Models\RecruiterProfile;
use App\Models\User;

test('an owner can review and authorize a shared recruiter profile on mobile', function () {
    $owner = User::factory()->create()->assignRole('employer');
    $person = User::factory()->create()->assignRole('employer');
    $company = Employer::factory()->active()->for($owner)->create(['name' => 'Blue Ridge Motors']);
    $company->hiringMembers()->forceCreate(['user_id' => $person->id, 'owner_id' => $owner->id, 'role' => 'recruiter',
        'accepted_at' => now(), 'expires_at' => now()->addWeek()]);
    $this->actingAs($person)->post(route('employer.teams.profiles.store', $company),
        ['title' => 'Service manager', 'intro' => 'I recruit service technicians.', 'consent' => 1])->assertSessionHasNoErrors();
    $this->actingAs($owner);
    visit(route('employer.teams.index', absolute: false))->on()->mobile()
        ->assertSee('I recruit service technicians.')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('Approve profile')
        ->assertSeeIn('#admin-confirm-subject', 'Blue Ridge Motors')
        ->click('.account-dialog[aria-labelledby=admin-confirm-title] footer .primary')
        ->assertSeeIn('.portal-toast', 'Recruiter profile approved.')
        ->assertSee('Revoke authorization')
        ->assertNoJavaScriptErrors();
    expect(RecruiterProfile::authorized()->sole()->user_id)->toBe($person->id);
});
