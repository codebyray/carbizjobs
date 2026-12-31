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

test('a candidate action filter stays selected as new requests arrive and are resolved', function () {
    $candidate = $this->entry->candidate;
    $candidate->applications()->create(['label' => 'Call dealership', 'follow_up_on' => now()->toDateString()]);
    $this->actingAs($candidate);
    $page = visit('/applications/actions?kind=question')->on()->mobile()
        ->assertSee('No open actions in this category.')->assertSeeIn('[data-live-status]', 'Auto-refresh');

    $message = $this->entry->communications()->forceCreate(['kind' => 'question', 'body' => 'Private content']);
    $page->script('window.dispatchEvent(new Event("portal-inbox-sync"))');
    $page->assertSeeIn('[data-live-list]', 'Answer question')->assertDontSee('Private content')
        ->assertDontSee('Call dealership')->assertSeeIn('.em-tabs [aria-current]', 'Questions (1)')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth');

    $message->forceFill(['answered_at' => now(), 'answer' => 'Private answer'])->save();
    $page->script('document.dispatchEvent(new Event("visibilitychange"))');
    $page->assertSeeIn('.em-tabs [aria-current]', 'Questions (0)')->assertDontSee('Answer question')
        ->click('.em-tabs a[href*="kind=follow"]')->assertSee('Call dealership')->assertNoJavaScriptErrors();
});

test('a candidate can respond to one employer question on their receipt', function () {
    $this->entry->communications()->forceCreate(['kind' => 'question', 'body' => 'What equipment have you used?',
        'next_steps' => 'Include the tools you use most.', 'expected_response_on' => now()->addWeek()]);
    $this->actingAs($this->entry->candidate);
    visit('/dashboard')->on()->mobile()
        ->assertSeeIn('[data-live-list]', 'Answer question')
        ->click('View all actions')->assertPathIs('/applications/actions')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('.em-tabs a[href*="kind=question"]')->assertQueryStringHas('kind', 'question')
        ->click('.recruiting-action')->assertPathIs('/submitted-applications/'.$this->entry->id)
        ->assertSee('Application timeline')->assertSee('Include the tools you use most.')->assertSee('Expected response by')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertSee('What equipment have you used?')->fill('candidate_answer', 'I use a digital alignment rack.')
        ->press('Send reply')->assertSeeIn('dialog[open]', 'only answer this request once')
        ->click('dialog[open] footer .primary')->assertSee('I use a digital alignment rack.')
        ->assertDontSee('Send reply')->assertNoJavaScriptErrors();

    visit('/applications/actions')->on()->mobile()->assertSee('0 open')->assertDontSee('Answer question');
});
