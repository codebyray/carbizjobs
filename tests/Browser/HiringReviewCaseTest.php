<?php

use App\Models\Employer;
use App\Models\EmployerReputation;
use App\Models\JobListing;
use App\Models\User;
use Illuminate\Support\Facades\DB;

test('mobile visitors can report retaliation, receive a private decision and request a second review', function () {
    $owner = User::factory()->create()->assignRole('employer');
    $company = Employer::factory()->active()->for($owner)->create(['name' => 'Oak Motors']);
    JobListing::factory()->published()->remote()->for($company)->create();
    DB::transaction(function () use ($company) {
        foreach (User::factory()->count(10)->create() as $candidate) {
            EmployerReputation::contribute($company->id, $candidate, ['overall' => 5, 'communication' => 4, 'professionalism' => 5]);
        }
    });

    $admin = User::factory()->create()->assignRole('admin');
    $this->actingAs($admin);
    visit(route('admin.companies.reputations.index', absolute: false))->on()->mobile()
        ->assertSee('same extreme rating')
        ->fill('review_note', 'We reviewed the group and found no evidence of manipulation.')
        ->press('Publish ratings')->assertSeeIn('#admin-confirm-subject', 'Oak Motors')
        ->click('.account-dialog[aria-labelledby=admin-confirm-title] footer .primary')
        ->assertSee('No hiring ratings in this queue.');

    $candidate = User::factory()->create()->assignRole('candidate');
    $this->actingAs($candidate);
    $details = 'Someone demanded that I give a perfect rating to get hired.';
    visit(route('companies.show', $company->profile_slug, absolute: false))->on()->mobile()
        ->click('Report a ratings concern')->assertSeeIn('dialog[open]', 'Oak Motors')
        ->select('dialog[open] select[name=reason]', 'pressure')
        ->fill('dialog[open] textarea[name=details]', $details)
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->press('Send report')->assertSee('My hiring ratings cases')->assertSee($details)
        ->assertNoJavaScriptErrors();

    $this->actingAs($admin);
    visit(route('admin.companies.reputations.index', absolute: false))->on()->mobile()
        ->click('Reports & disputes')->assertSee($details)
        ->select('action', 'dismiss')->fill('decision', 'We need more evidence to confirm this concern.')
        ->press('Resolve case')->assertSeeIn('#admin-confirm-subject', 'Oak Motors')
        ->click('.account-dialog[aria-labelledby=admin-confirm-title] footer .primary')
        ->assertSee('No hiring ratings cases here.')->assertNoJavaScriptErrors();

    $this->actingAs($candidate);
    visit(route('disputes.index', absolute: false))->on()->mobile()
        ->click('Hiring ratings cases')->assertSee('We need more evidence')
        ->click('Appeal decision')->fill('details', 'I now have a written copy of this request.')
        ->press('Submit appeal')->click('.account-dialog[aria-labelledby=admin-confirm-title] footer .primary')
        ->assertSee('Appeal pending')->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertNoJavaScriptErrors();
});
