<?php

use App\Actions\InviteCandidate;
use App\Enums\LinkType;
use App\Models\ApplicationSubmission;
use App\Models\CandidateProfile;
use App\Models\CandidateSearch;
use App\Models\Employer;
use App\Models\JobInvitationTemplate;
use App\Models\JobListing;
use App\Models\TalentPool;
use App\Models\User;

beforeEach(function () {
    $this->owner = User::factory()->create()->assignRole('employer');
    $company = Employer::factory()->active()->for($this->owner)->create();
    $this->job = JobListing::factory()->remote()->published()->for($company)->create(['title' => 'Service Advisor']);
    CandidateProfile::forceCreate([
        'user_id' => User::factory()->create()->assignRole('candidate')->id,
        'handle' => 'alex-rivera', 'display_name' => 'Alex Rivera', 'headline' => 'Service advisor',
        'visibility' => 'employers', 'discoverable' => true, 'accepts_contact' => true,
    ]);
    $this->actingAs($this->owner);
});

test('a candidate accepts on mobile and submits Quick Apply with separate consent', function () {
    $this->job->forceFill(['link_type' => LinkType::OnSite, 'apply_url' => null])->save();
    $profile = CandidateProfile::sole();
    $invite = (new InviteCandidate)->send($this->owner, $profile->id, [
        'employer_id' => $this->job->employer_id, 'job_listing_id' => $this->job->id,
        'message' => 'Hello {first_name}, would you like to apply for our {job} position?',
    ]);
    $this->actingAs($profile->user);
    visit('/invitations')->on()->mobile()
        ->assertSee('Hello Alex, would you like to apply for our Service Advisor position?')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->press('Accept invitation')->assertSee('Tell the employer you’re interested?')
        ->click('dialog[open] footer .primary')->assertSee('Invitation accepted.')
        ->click('Quick Apply')->fill('experience', 'Five years of service experience')
        ->press('Review application')->check('input[name="consent"]')->press('Submit application')
        ->assertSeeIn('.portal-toast', 'Application submitted.')->assertNoJavaScriptErrors();
    expect($invite->refresh()->application_submission_id)->toBe(ApplicationSubmission::sole()->id);
});

test('an owner can personalize and confirm a job invitation from a mobile suggestion', function () {
    $template = JobInvitationTemplate::forceCreate([
        'sender_id' => $this->owner->id, 'name' => 'Welcome', 'message' => 'Welcome {first_name}, we would love your help as a {job}.',
    ]);
    visit('/candidate-search/recommendations')->on()->mobile()
        ->click('Invite to apply')->assertSee('Invite Alex Rivera to apply')
        ->assertSee('Hi Alex, your experience caught my attention.')
        ->select('select[aria-label="Invitation template"]', (string) $template->id)
        ->assertSee('Welcome Alex, we would love your help as a Service Advisor.')
        ->fill('textarea[name=message]', 'Hello {first_name}, your experience is ideal for our {job} position.')
        ->assertSee('Hello Alex, your experience is ideal for our Service Advisor position.')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->check('pipeline')->press('Send invitation')->assertSee('This uses one contact.')
        ->click('dialog[open] footer .primary')->assertSee('Invitation sent.')
        ->assertSee('Pipeline record')->assertSee('Hello Alex, your experience is ideal for our Service Advisor position.')
        ->click('Sourcing analytics')->assertPathIs('/analytics/sourcing')
        ->assertSee('1 of 1 suggestions')->assertSee('0 accepted of 1 sent')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('[aria-label="Results by channel"] button:first-child')
        ->assertSeeIn('table[aria-label="Results by channel · invitations"]', 'Suggested candidates')
        ->click('7 days')->assertSee('1 of 1 suggestions')
        ->assertNoJavaScriptErrors();
});

test('previous applicants can be pooled from the inbox and reopened through the original record', function () {
    $candidate = User::factory()->create()->assignRole('candidate');
    $entry = ApplicationSubmission::forceCreate([
        'job_listing_id' => $this->job->id, 'owner_id' => $this->owner->id, 'user_id' => $candidate->id,
        'job_title' => $this->job->title, 'company_name' => $this->job->employer->name, 'rejected_at' => now(),
        'applicant' => ['name' => 'Casey Taylor', 'email' => $candidate->email, 'experience' => 'Three years', 'responses' => []],
    ]);
    visit('/applicants?application='.$entry->id)->click('Add to pool')
        ->assertSee('Only people who can read this application')
        ->select('dialog[open] select[name=destination]', $this->job->employer_id.':new')
        ->fill('dialog[open] input[name=name]', 'Upcoming roles')->press('Add candidate')
        ->assertSee('Candidate added to talent pool')->assertNoJavaScriptErrors();
    visit('/talent-pools')->assertSee('Casey Taylor')->assertSee('Restricted to application readers')
        ->click('.shortlist-actions a')->assertPathIs('/applicants/'.$entry->id.'/record')
        ->assertSee('Casey Taylor')->assertNoJavaScriptErrors();
});

test('an employer can create a shared pool from a suggestion and manage it on mobile', function () {
    visit('/candidate-search/recommendations')->on()->mobile()
        ->click('Add to pool')->assertSee('Add Alex Rivera to a pool')
        ->select('dialog[open] select[name=destination]', $this->job->employer_id.':new')
        ->fill('dialog[open] input[name=name]', 'Future advisors')
        ->fill('dialog[open] input[name=tags]', 'Service, Fleet')
        ->fill('dialog[open] textarea[name=note]', 'Strong service background')
        ->press('Add candidate')->assertSee('Candidate added to talent pool')->assertNoJavaScriptErrors();

    visit('/talent-pools')->on()->mobile()
        ->assertSee('Future advisors')->assertSee('Strong service background')->assertSee('fleet')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('Tags & note')->fill('dialog[open] textarea[name=note]', 'Check availability')
        ->press('Save changes')->assertSee('Check availability')
        ->click('Remove')->assertSee('Remove Alex Rivera')
        ->click('dialog[open] footer .primary')->assertSee('No candidates to show')
        ->assertNoJavaScriptErrors();
});

test('an employer can add a prospect to an existing pool and filter by tag', function () {
    visit('/talent-pools')->click('New pool')->fill('dialog[open] input[name=name]', 'Field services')
        ->press('Create pool')->assertSee('Talent pool created')->assertSee('Field services');
    $pool = TalentPool::sole();
    visit('/candidate-search')->click('Add to pool')
        ->select('dialog[open] select[name=destination]', $pool->employer_id.':'.$pool->id)
        ->fill('dialog[open] input[name=tags]', 'Diesel')
        ->press('Add candidate')->assertSee('Candidate added to talent pool');
    visit('/talent-pools')->click('.shortlist-tags a')->assertQueryStringHas('tag', 'diesel')
        ->assertSee('Alex Rivera')->click('Rename')->fill('dialog[open] input[name=name]', 'Service team')
        ->press('Save name')->assertSee('Talent pool renamed')->assertSee('Service team')
        ->click('Delete pool')->click('dialog[open] footer .primary')
        ->assertSee('No talent pools yet')->assertNoJavaScriptErrors();
});

test('owners can review a match and open contact for the chosen role', function () {
    visit('/candidate-search')->click('.em-heading a[href*="recommendations"]')
        ->assertSee('Why this match')->assertSee('Alex Rivera')
        ->click('.contact-trigger')->assertSee('Contact Alex Rivera')
        ->assertSelected('job_listing_id', (string) $this->job->id)
        ->assertNoJavaScriptErrors();
});

test('employers can create and pause saved candidate alerts on mobile', function () {
    visit('/candidate-search')->on()->mobile()->click('Save current search')
        ->fill('dialog[open] input[name=name]', 'Future hires')
        ->select('dialog[open] select[name=frequency]', 'daily')->press('Save search')
        ->assertSee('Candidate search saved')->assertSee('Future hires')
        ->click('[aria-label="Manage alerts for Future hires"]')
        ->select('dialog[open] select[name=frequency]', 'off')->press('Save alerts')
        ->assertSee('Search alerts turned off')->assertSee('Alerts off')->assertNoJavaScriptErrors();
    expect(CandidateSearch::sole()->frequency)->toBe('off');
});
