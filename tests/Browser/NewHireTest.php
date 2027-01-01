<?php

use App\Enums\LinkType;
use App\Models\ApplicationSubmission;
use App\Models\Employer;
use App\Models\JobListing;
use App\Models\JobOffer;
use App\Models\NewHire;
use App\Models\User;

beforeEach(function () {
    $this->shift = now('America/Denver')->toImmutable()->addWeek()->setTime(8, 0);
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->candidate = User::factory()->create()->assignRole('candidate');
    $company = Employer::factory()->active()->for($this->owner)->create();
    $job = JobListing::factory()->published()->remote()->for($company)->create(['link_type' => LinkType::OnSite, 'apply_url' => null]);
    $entry = ApplicationSubmission::forceCreate([
        'job_listing_id' => $job->id, 'owner_id' => $this->owner->id, 'user_id' => $this->candidate->id,
        'job_title' => 'Service advisor', 'company_name' => $company->name, 'applicant' => ['name' => 'Casey Candidate'],
        'hired_at' => now(),
    ]);
    $offer = JobOffer::forceCreate([
        'job_listing_id' => $job->id, 'employer_id' => $company->id, 'owner_id' => $this->owner->id,
        'candidate_id' => $this->candidate->id, 'application_submission_id' => $entry->id,
        'status' => 'accepted', 'hired_at' => now(), 'resolved_at' => now(), 'expires_at' => now()->addDay(),
        'terms' => ['candidate' => 'Casey Candidate', 'title' => 'Service advisor', 'company' => $company->name,
            'fields' => ['zone' => 'America/Denver', 'start' => now()->addWeek()->toDateString(), 'location' => 'Denver, CO']],
    ]);
    $this->hire = NewHire::forceCreate(['job_offer_id' => $offer->id])->refresh();
});

test('a candidate can withdraw before starting from a mobile workspace with explicit confirmation', function () {
    $this->actingAs($this->candidate);
    visit('/new-hires')->on()->mobile()->click('Service advisor')
        ->press('Withdraw before starting')->assertSeeIn('dialog[open]', 'You cannot undo it')
        ->click('dialog[open] footer .primary')->assertSee('Onboarding is closed')
        ->assertDontSee('Withdraw before starting')->click('← New hire workspace')
        ->assertSee('Withdrawn (1)')->click('a[href$="?view=withdrawn"]')->assertSee('Service advisor')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')->assertNoJavaScriptErrors();
    expect($this->hire->refresh()->candidate_withdrew_at)->not->toBeNull();
});

test('a mobile employer can see a placement and share a follow-up without changing onboarding progress', function () {
    $this->hire->offer->forceFill([
        'created_at' => now()->subDays(12), 'resolved_at' => now()->subDays(10),
        'hiring_started_at' => now()->subDays(13), 'hired_at' => now()->subDays(9),
    ])->save();
    $this->hire->forceFill(['stage' => 'ready', 'details' => [
        'start' => now('America/Denver')->subDays(7)->toDateString(), 'location' => 'Main office', 'contact' => 'Lee',
        'email' => 'lee@example.com', 'phone' => null,
    ]])->save();
    $this->hire->forceFill(['candidate_confirmed_at' => now(), 'employer_confirmed_at' => now()])->save();
    $this->actingAs($this->owner);
    visit('/new-hires')->on()->mobile()->click('Hiring outcomes')
        ->assertSee('From offer to start')->assertSee('Confirmed starts')->assertSee('1 start from 1 offer sent')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('a.em-btn[href$="/new-hires"]')->click('Casey Candidate')
        ->press('Remind me · Day 30')->click('dialog[open] footer .primary')
        ->assertSee('Turn off reminder · Day 30')->press('Going well')->click('dialog[open] footer .primary')
        ->assertSee('Follow-up shared.')->assertSee('5 of 5 steps complete')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')->assertNoJavaScriptErrors();
    expect($this->hire->refresh()->follow_ups['employer'][7]['response'])->toBe('going_well');
});

test('candidate and employer check-ins use a mobile confirmation dialog and can be corrected', function (bool $owner) {
    $this->hire->forceFill(['stage' => 'ready', 'details' => [
        'start' => now('America/Denver')->toDateString(), 'location' => 'Main office', 'contact' => 'Lee',
        'email' => 'lee@example.com', 'phone' => null,
    ]])->save();
    $this->actingAs($owner ? $this->owner : $this->candidate);
    visit('/new-hires')->on()->mobile()->assertSee('Needs you (1)')
        ->click($owner ? 'Casey Candidate' : 'Service advisor')
        ->press($owner ? 'Confirm new hire started' : 'Confirm I started')
        ->assertSeeIn('dialog[open]', 'started work')->click('dialog[open] footer .primary')
        ->assertSee('4 of 5 steps complete')->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->press('Undo my confirmation')->click('dialog[open] footer .primary')
        ->assertSee('3 of 5 steps complete')->assertNoJavaScriptErrors();
    expect($this->hire->refresh()->candidate_confirmed_at)->toBeNull()->and($this->hire->employer_confirmed_at)->toBeNull();
})->with([true, false]);

test('an owner publishes a first-day schedule and replies to a question on mobile', function () {
    $this->hire->forceFill(['stage' => 'ready', 'details' => [
        'start' => $this->shift->toDateString(), 'location' => 'Service desk', 'contact' => 'Lee',
        'email' => 'lee@example.com', 'phone' => null,
    ]])->save();
    $this->hire->questions()->forceCreate(['question' => 'Where do I park?']);
    $this->actingAs($this->owner);
    visit('/new-hires')->on()->mobile()->assertSee('Answer first-day questions')
        ->click('Casey Candidate')->click('Prepare first-day plan')
        ->fill('arrival_time', '08:00')->fill('end_time', '17:00')
        ->fill('arrival', 'Ask for Lee')->fill('schedule', 'Orientation at 9')
        ->fill('dress', 'Company polo')->fill('bring', 'Work boots')->fill('provided', 'Tools')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->press('Share first-day plan')->click('dialog[open] footer .primary')
        ->assertSee('Awaiting acknowledgment')->assertSee($this->shift->format('g:i A T'))->assertSee('Work boots')
        ->assertSee('Where do I park?')->fill('answer', 'In the west lot')
        ->press('Send answer')->click('dialog[open] footer .primary')
        ->assertSee('In the west lot')->assertSee('1 of 1 answered')->assertNoJavaScriptErrors();
    expect($this->hire->refresh()->first_day_revision)->toBe(1);
});

test('a new hire asks a first-day question and acknowledges a plan on mobile', function () {
    $this->hire->forceFill(['stage' => 'ready', 'details' => [
        'start' => $this->shift->toDateString(), 'location' => 'Service desk', 'contact' => 'Lee',
        'email' => 'lee@example.com', 'phone' => null,
    ], 'first_day_shared_at' => now(), 'first_day_revision' => 1, 'first_day' => [
        'start' => $this->shift->toIso8601String(), 'end' => $this->shift->addHours(9)->toIso8601String(),
        'arrival' => 'Ask for Lee', 'schedule' => 'Shop tour', 'dress' => null, 'bring' => null, 'provided' => null,
    ]])->save();
    $this->actingAs($this->candidate);
    visit('/new-hires')->on()->mobile()->click('Service advisor')
        ->assertSee('Shop tour')->assertSee('Add to calendar')->assertDontSee('Edit first-day plan')
        ->fill('question', 'Is parking onsite?')->press('Send question')->click('dialog[open] footer .primary')
        ->assertSee('Is parking onsite?')->assertSee('Awaiting employer reply')
        ->press('Acknowledge first-day plan')->click('dialog[open] footer .primary')
        ->assertSee('4 of 5 steps complete')->assertSee('Acknowledged')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')->assertNoJavaScriptErrors();
    expect($this->hire->refresh()->first_day_acknowledged_at)->not->toBeNull();
});

test('an owner adds an individual checklist task with the offer date and can reassign it', function () {
    $this->actingAs($this->owner);
    visit('/new-hires')->click('Casey Candidate')->click('Add task')
        ->fill('input[name=title]', 'Set up shop uniform')
        ->press('Save task')->click('dialog[open] footer .primary')
        ->assertSee('Set up shop uniform')->assertSee('Employer (you)')
        ->click('article.hire-task summary')->select('article.hire-task select[name=assignee]', 'candidate')
        ->press('Save changes')->click('dialog[open] footer .primary')
        ->assertSee('Task updated.')->assertDontSee('Mark complete')->assertNoJavaScriptErrors();
    expect($this->hire->tasks()->sole()->assignee)->toBe('candidate');
});

test('a mobile employer customizes a shop starter and applies the preview to a confirmed hire', function () {
    $this->actingAs($this->owner);
    visit('/new-hires')->on()->mobile()->click('Checklist templates')
        ->click('[aria-label="Customize Technician shop setup"]')
        ->assertSee('Checklist tasks')->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->press('Add task')->fill('input[name="items[4][title]"]', 'Introduce the foreman')
        ->press('Save template')->assertSee('Checklist template saved.')
        ->click('← New hire workspace')->click('Casey Candidate')->click('Use template')
        ->assertSee('Technician shop setup')->assertSee('Introduce the foreman')
        ->press('Apply template')->click('dialog[open] footer .primary')
        ->assertSee('0 of 5 tasks done')->assertSee('1 of 8 steps complete')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertNoJavaScriptErrors();
    expect($this->hire->tasks()->where('assignee', 'candidate')->count())->toBe(2);
});

test('a candidate can complete their own task on mobile', function () {
    $this->hire->tasks()->forceCreate(['title' => 'Review shop rules', 'assignee' => 'candidate', 'day_offset' => 0]);
    $this->actingAs($this->candidate);
    visit('/new-hires')->on()->mobile()->click('Service advisor')
        ->assertSee('Review shop rules')->assertDontSee('Use template')
        ->press('Mark complete')->click('dialog[open] footer .primary')
        ->assertSee('1 of 1 tasks done')->assertSee('Reopen')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertNoJavaScriptErrors();
});

test('an employer shares a plan from the mobile workspace', function () {
    $this->actingAs($this->owner);
    visit('/new-hires')->on()->mobile()->assertSee('Needs you (1)')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('Casey Candidate')->assertSee('Prepare start details')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->fill('location', 'Customer service desk')->fill('contact', 'Jordan Smith')->fill('email', 'lead@example.com')
        ->press('Share start details')->assertSeeIn('dialog[open]', 'Casey Candidate')
        ->click('dialog[open] footer .primary')->assertSee('Waiting for candidate review')
        ->assertSee('Customer service desk')->assertSee('2 of 3 steps complete')->assertNoJavaScriptErrors();
    expect($this->hire->refresh()->stage)->toBe('review');
});

test('a candidate confirms the latest details on a phone and can flag a correction', function () {
    $this->hire->forceFill(['stage' => 'review', 'details' => [
        'start' => now()->addWeek()->toDateString(), 'location' => 'North entrance', 'contact' => 'Alex',
        'email' => 'service-advisor-onboarding@example.com', 'phone' => null,
    ]])->save();
    $this->actingAs($this->candidate);
    visit('/new-hires')->on()->mobile()->click('Service advisor')->assertSee('North entrance')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->press('Confirm start details')->click('dialog[open] footer .primary')->assertSee('3 of 3 steps complete')
        ->click('Need a correction?')->select('select[name=correction]', 'location')
        ->press('Request correction')->click('dialog[open] footer .primary')
        ->assertSee('Reporting location needs review')->assertNoJavaScriptErrors();
    expect($this->hire->refresh()->stage)->toBe('changes');
});
