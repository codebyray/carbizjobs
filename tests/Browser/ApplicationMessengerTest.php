<?php

use App\Enums\LinkType;
use App\Models\ApplicationCommunication;
use App\Models\ApplicationSubmission;
use App\Models\Employer;
use App\Models\JobListing;
use App\Models\User;

beforeEach(function () {
    $this->owner = User::factory()->create()->assignRole('employer');
    $company = Employer::factory()->active()->for($this->owner)->create();
    $job = JobListing::factory()->published()->for($company)->create([
        'workplace' => 'remote', 'city' => null, 'zip_code' => null, 'state_code' => null, 'link_type' => LinkType::OnSite,
    ]);
    foreach (['Alex Hunter', 'Cameron Bell'] as $name) {
        $candidate = User::factory()->create()->assignRole('candidate');
        $this->entry = ApplicationSubmission::forceCreate([
            'job_listing_id' => $job->id, 'owner_id' => $this->owner->id, 'user_id' => $candidate->id,
            'job_title' => 'Lead technician', 'company_name' => 'Auto Service', 'applicant' => ['name' => $name, 'email' => $candidate->email],
        ]);
    }
    $this->actingAs($this->owner);
});

test('employer previews both recipients, edits and confirms a bulk update from a saved template on mobile', function () {
    visit('/applicants')->on()->mobile()
        ->click('Response templates')
        ->fill('name', 'Our first update')
        ->fill('communication_body', 'Thanks {name}. Your application for {job} is still under consideration.')
        ->press('Save template')->assertSee('Our first update')
        ->click('← Applicants')
        ->click('.application-bulk input')->click('.application-bulk button')
        ->assertPathIs('/applicants/compose')
        ->select('select[name=choice]', '6')
        ->fill('next_steps', 'Please bring two references.')
        ->fill('expected_response_on', now()->addWeek()->toDateString())
        ->press('Preview messages')
        ->assertSee('Thanks Alex Hunter. Your application for Lead technician')
        ->assertSee('Thanks Cameron Bell. Your application for Lead technician')
        ->assertSee('Please bring two references.')->assertSee('Expected response by')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->press('Edit message')->fill('communication_body', 'Hello {name}, we are still reviewing your application.')
        ->press('Preview messages')->assertSee('Hello Cameron Bell, we are still reviewing')
        ->press('Send 2 updates')->assertSeeIn('dialog[open]', '2 private updates')
        ->click('dialog[open] footer [autofocus]')->assertSee('Review updates')
        ->press('Send 2 updates')->click('dialog[open] footer .primary')
        ->assertSee('2 private updates sent.')->assertSee('Still under consideration')
        ->assertNoJavaScriptErrors();

    expect(ApplicationCommunication::count())->toBe(2);
});

test('a candidate can respond to one employer question on their receipt', function () {
    $this->entry->communications()->forceCreate(['kind' => 'question', 'body' => 'What equipment have you used?',
        'next_steps' => 'Include the tools you use most.', 'expected_response_on' => now()->addWeek()]);
    $this->actingAs($this->entry->candidate);
    visit('/submitted-applications/'.$this->entry->id)->on()->mobile()
        ->assertSee('Application timeline')->assertSee('Include the tools you use most.')->assertSee('Expected response by')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertSee('What equipment have you used?')->fill('candidate_answer', 'I use a digital alignment rack.')
        ->press('Send reply')->assertSeeIn('dialog[open]', 'only answer this request once')
        ->click('dialog[open] footer .primary')->assertSee('I use a digital alignment rack.')
        ->assertDontSee('Send reply')->assertNoJavaScriptErrors();
});
