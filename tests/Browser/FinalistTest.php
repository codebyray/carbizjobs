<?php

use App\Enums\LinkType;
use App\Models\ApplicationSubmission;
use App\Models\Employer;
use App\Models\Finalist;
use App\Models\JobListing;
use App\Models\User;

test('an owner can request and complete a mobile evaluation, then prepare an offer separately', function () {
    $owner = User::factory()->create()->assignRole('employer');
    $company = Employer::factory()->active()->for($owner)->create();
    $job = JobListing::factory()->published()->remote()->for($company)->create(['link_type' => LinkType::OnSite]);
    $candidate = User::factory()->create()->assignRole('candidate');
    $entry = ApplicationSubmission::forceCreate([
        'job_listing_id' => $job->id, 'owner_id' => $owner->id, 'user_id' => $candidate->id,
        'job_title' => $job->title, 'company_name' => $company->name,
        'applicant' => ['name' => 'Alex Applicant', 'email' => $candidate->email, 'experience' => 'Diesel engines'],
    ]);
    $this->actingAs($owner);
    visit('/applicants?application='.$entry->id)->on()->mobile()
        ->click('[aria-label="Add Alex Applicant to finalists"]')
        ->click('dialog[open] footer .primary')
        ->assertSeeIn('.portal-toast', 'Added to finalists')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->select('select[name=reviewer]', (string) $owner->id)
        ->press('Request evaluation')->click('dialog[open] footer .primary')
        ->assertSee('Your evaluation')
        ->select('select[name=recommendation]', 'advance')->fill('feedback', 'Strong diagnostics')
        ->press('Submit evaluation')->click('dialog[open] footer .primary')
        ->assertSee('1 of 1 submitted')->assertSee('Strong diagnostics')
        ->select('select[name=status]', 'offer')->fill('reason', 'Confirmed experience')
        ->press('Record decision')->click('dialog[open] footer .primary')
        ->assertSee('Confirmed experience')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('Prepare job offer')->assertSee('Prepare job offer')->assertNoJavaScriptErrors();
    expect(Finalist::sole()->status)->toBe('offer');
    $this->assertDatabaseCount('job_offers', 0);
    visit('/finalists')->on()->mobile()->assertSee('Alex Applicant')->assertSee('Selected for offer')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')->assertNoJavaScriptErrors();
});
