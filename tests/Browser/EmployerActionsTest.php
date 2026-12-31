<?php

use App\Enums\LinkType;
use App\Models\ApplicationSubmission;
use App\Models\Employer;
use App\Models\JobListing;
use App\Models\User;

test('an employer can adjust deadlines, filter and open a specific applicant on mobile', function () {
    $owner = User::factory()->create()->assignRole('employer');
    $company = Employer::factory()->active()->for($owner)->create();
    $job = JobListing::factory()->published()->for($company)->create([
        'workplace' => 'remote', 'city' => null, 'zip_code' => null, 'state_code' => null, 'link_type' => LinkType::OnSite,
    ]);
    $user = User::factory()->create()->assignRole('candidate');
    $entry = ApplicationSubmission::forceCreate([
        'job_listing_id' => $job->id, 'owner_id' => $owner->id, 'user_id' => $user->id,
        'job_title' => $job->title, 'company_name' => $company->name, 'created_at' => now()->subDays(3),
        'applicant' => ['name' => 'Casey Taylor', 'email' => $user->email, 'experience' => 'Three years', 'responses' => []],
    ]);
    $this->actingAs($owner);

    visit('/dashboard')->on()->mobile()
        ->assertSeeIn('[data-live-list]', 'Casey Taylor')->click('View all actions')
        ->assertPathIs('/action-center')->assertSee('1 overdue')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('My recruiting deadlines')->fill('review', '4')->click('Save deadlines')
        ->assertSee('Recruiting deadlines saved.')->assertDontSee('1 overdue')
        ->click('.em-tabs a[href*="kind=review"]')
        ->assertSee('Candidate record')->assertSeeIn('.recruiting-action', 'Casey Taylor')
        ->click('.recruiting-action')->assertPathIs('/applicants')
        ->assertQueryStringHas('application', (string) $entry->id)
        ->assertSee('Mark reviewed')->assertNoJavaScriptErrors();
});

test('employers can opt into applicant reminders from the mobile action center', function () {
    $owner = User::factory()->create()->assignRole('employer');
    $this->actingAs($owner);

    visit('/action-center')->on()->mobile()
        ->click('Reminder preferences')->assertPathIs('/notifications/preferences')
        ->assertSee('Weekly outstanding applications')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->check('input[name="channels[applicant_reminder][inbox]"]')
        ->check('input[name="channels[recruiting_digest][mail]"]')
        ->click('Save preferences')->assertSee('Notification preferences saved.')
        ->assertChecked('input[name="channels[applicant_reminder][inbox]"]')
        ->assertChecked('input[name="channels[recruiting_digest][mail]"]')
        ->assertNoJavaScriptErrors();
});
