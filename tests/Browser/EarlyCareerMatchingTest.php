<?php

use App\Models\CandidateProfile;
use App\Models\Employer;
use App\Models\JobAlert;
use App\Models\JobListing;
use App\Models\TradeSchool;
use App\Models\User;

beforeEach(function () {
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->org = Employer::factory()->active()->for($this->owner)->create(['name' => 'Sierra College']);
    $this->job = JobListing::factory()->remote()->published()->for($this->org)->create(['title' => 'Workshop opening', 'program_type' => 'apprenticeship']);
    $this->candidate = User::factory()->create()->assignRole('candidate');
});

test('owners can narrow suggestions on mobile and start an early career invitation', function () {
    CandidateProfile::forceCreate([
        'user_id' => $this->candidate->id, 'handle' => 'riley-tech', 'display_name' => 'Riley Park', 'headline' => 'New to the field',
        'visibility' => 'employers', 'discoverable' => true, 'accepts_contact' => true, 'career_stage' => 'student',
        'opportunity_types' => ['apprenticeship'], 'graduation_month' => '2028-06', 'available_from' => '2028-05',
    ]);
    $this->actingAs($this->owner);
    visit('/candidate-search/recommendations')->on()->mobile()
        ->click('Students & early careers')->select('opportunity', 'apprenticeship')
        ->select('career_stage', 'student')->press('Show suggestions')
        ->assertSelected('career_stage', 'student')->assertSee('Seeking · Apprenticeship')
        ->assertSee('Available from · May 2028')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('Invite to apply')->assertSee('Invite Riley Park to apply')
        ->assertSelected('job_listing_id', (string) $this->job->id)
        ->assertSee('hands-on projects')->assertNoJavaScriptErrors();
});

test('a candidate can create a program alert from school and open matching jobs on mobile', function () {
    $school = TradeSchool::forceCreate([
        'employer_id' => $this->org->id, 'owner_id' => $this->owner->id, 'name' => $this->org->name, 'city' => 'Fresno',
        'state_code' => 'CA', 'website' => 'https://example.org', 'summary' => 'Learn hands-on automotive service.',
        'evidence' => 'Staff directory entry', 'status' => 'verified',
    ]);
    $program = $school->programs()->create(['name' => 'Hybrid diagnostics', 'format' => 'On campus', 'credential' => 'Diploma', 'months' => 10, 'description' => 'Troubleshoot electric powertrains.']);
    $school->jobs()->attach($this->job, ['employer_id' => $this->org->id, 'school_program_id' => $program->id, 'featured_at' => now()]);
    $this->actingAs($this->candidate);
    visit(parse_url($school->publicUrl(), PHP_URL_PATH))->on()->mobile()
        ->click('Get program job alerts')->assertSelected('campus', 'program-'.$program->id)
        ->assertSee('1 job matches now')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->press('Create alert')->click('View matches')
        ->assertQueryStringHas('campus', 'program-'.$program->id)
        ->assertSee('Workshop opening')->assertNoJavaScriptErrors();
    expect(JobAlert::sole()->filters)->toBe(['campus' => 'program-'.$program->id]);
});
