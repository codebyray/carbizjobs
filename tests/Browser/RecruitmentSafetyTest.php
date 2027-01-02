<?php

use App\Models\CandidateProfile;
use App\Models\ContactRequest;
use App\Models\Employer;
use App\Models\JobListing;
use App\Models\JobReport;
use App\Models\MessageReport;
use App\Models\SupportTicket;
use App\Models\User;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->company = Employer::factory()->active()->for($this->owner)->create(['name' => 'Summit Garage']);
    $this->job = JobListing::factory()->remote()->published()->for($this->company)->create(['title' => 'Service lead', 'apply_url' => 'https://bit.ly/short']);
});

test('a phone user can report a suspicious application site without continuing or losing the job', function () {
    visit(route('jobs.out', ['direct', $this->job], false))->on()->mobile()
        ->assertSee('Check the application link')->assertSee('bit.ly')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('Report a concern')->assertSeeIn('#job-report[open]', 'Service lead')
        ->select('#job-report select[name="reason"]', 'destination')
        ->press('Send report')->assertSeeIn('.portal-toast', 'Thank you. Your report was sent to our review team.')
        ->click('Go back')->assertSee('Service lead')->assertSee('shortened link')
        ->assertNoJavaScriptErrors();
    expect(JobReport::sole()->reason)->toBe('destination')->and($this->job->clicks()->count())->toBe(0);
});

test('a candidate can report a payment request without including safety guidance in the evidence', function () {
    $body = 'Please send a gift card to cover the equipment fee.';
    $candidate = User::factory()->create()->assignRole('candidate');
    $profile = CandidateProfile::forceCreate([
        'user_id' => $candidate->id, 'display_name' => 'Alex Rivera', 'handle' => 'alex-rivera',
        'visibility' => 'employers', 'accepts_contact' => true,
    ]);
    $thread = ContactRequest::forceCreate([
        'candidate_profile_id' => $profile->id, 'employer_id' => $this->company->id,
        'sender_id' => $this->owner->id, 'status' => 'accepted', 'responded_at' => now(), 'introduction' => 'Meet our service team.',
    ]);
    $this->actingAs($this->owner)->postJson(route('messages.show', $thread), [
        'body' => $body, 'client_id' => (string) Str::uuid(),
    ])->assertCreated();
    $this->actingAs($candidate);

    visit(route('messages.show', $thread, false))->on()->mobile()
        ->assertSeeIn('.pm-entry', 'Before you respond')
        ->click('[data-report-message]')->assertSeeIn('#message-report [data-excerpt]', $body)
        ->select('#message-report select[name="reason"]', 'scam')->press('Send report')
        ->assertSeeIn('.pm-entry', 'Reported')->assertNoJavaScriptErrors();
    expect(MessageReport::sole()->evidence)->toBe($body);
});

test('a signed-in candidate can report the right company from employer details', function () {
    $this->actingAs(User::factory()->create()->assignRole('candidate'));
    visit(route('companies.show', $this->company->profile_slug, false))->on()->mobile()
        ->click('Employer details')->click('.trust-facts a[href*="reported_company"]')
        ->assertSee('Reporting possible impersonation of Summit Garage')
        ->assertSee('Safety cases receive high priority automatically.')
        ->fill('body', 'This company is being impersonated.')
        ->press('Submit request')->assertSee('Resolution history')->assertSee('Possible impersonation of Summit Garage')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')->assertNoJavaScriptErrors();
    expect(SupportTicket::sole()->related_company_id)->toBe($this->company->id);
});
