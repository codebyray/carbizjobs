<?php

use App\Models\CandidateProfile;
use App\Models\ContactRequest;
use App\Models\Employer;
use App\Models\SkillEndorsement;
use App\Models\User;

beforeEach(function () {
    $this->candidate = User::factory()->create()->assignRole('candidate');
    $this->reviewer = User::factory()->create()->assignRole('employer');
    $company = Employer::factory()->active()->for($this->reviewer)->create(['name' => 'Westside Auto']);
    $this->profile = CandidateProfile::forceCreate(['user_id' => $this->candidate->id, 'handle' => 'sam-park', 'display_name' => 'Sam Park',
        'headline' => 'Technician', 'intro' => 'I work on diesel trucks.', 'skills' => 'Diagnostics, Brakes', 'visibility' => 'public']);
    $this->contact = ContactRequest::forceCreate(['candidate_profile_id' => $this->profile->id, 'employer_id' => $company->id,
        'sender_id' => $this->reviewer->id, 'status' => 'accepted', 'introduction' => 'We have an open technician role.']);
});

test('candidates can start from an accepted contact and cancel on mobile', function () {
    $this->actingAs($this->candidate);
    visit('/contact-requests')->on()->mobile()->click('Request endorsement')
        ->assertSelected('contact', (string) $this->contact->id)->select('skill', 'Brakes')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->press('Send request')->assertSeeIn('#admin-confirm-subject', 'endorse this skill')
        ->click('.account-dialog footer .primary')->assertSee('Endorsement requested.')
        ->press('Cancel request')->click('.account-dialog footer .primary')->assertSee('Request cancelled.')
        ->assertNoJavaScriptErrors();
    expect(SkillEndorsement::sole()->status)->toBe('cancelled');
});

test('employers attest to observed work and can withdraw on mobile', function () {
    $this->actingAs($this->reviewer);
    $row = SkillEndorsement::forceCreate(['contact_request_id' => $this->contact->id, 'skill_key' => SkillEndorsement::keyFor('Brakes')]);
    visit('/endorsement-requests')->on()->mobile()->assertSee('Sam Park')->assertSee('Brakes')
        ->select('basis', 'work')->check('confirm')->press('Endorse skill')
        ->assertSeeIn('#admin-confirm-subject', 'Westside Auto')->click('.account-dialog footer .primary')
        ->assertSee('Skill endorsed.')->assertSee('Worked together')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->press('Withdraw endorsement')->click('.account-dialog footer .primary')
        ->assertSee('Endorsement withdrawn.')->assertNoJavaScriptErrors();
    expect($row->refresh()->status)->toBe('withdrawn');
});

test('candidates confirm audience changes before an endorsement appears on their profile', function () {
    $this->actingAs($this->candidate);
    SkillEndorsement::forceCreate(['contact_request_id' => $this->contact->id, 'skill_key' => SkillEndorsement::keyFor('Brakes'),
        'status' => 'endorsed', 'basis' => 'work', 'responded_at' => now()]);
    visit('/professional-profile')->on()->mobile()->click('a.em-link[href$="/endorsements"]')
        ->assertSelected('visibility', 'private')->select('visibility', 'profile')->press('Update visibility')
        ->assertSeeIn('#admin-confirm-subject', 'including the public')->click('.account-dialog footer .primary')
        ->assertSee('Endorsement visibility updated.')->click('Preview profile')
        ->assertSeeIn('#endorsements', 'Westside Auto')->assertSee('Worked together')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('Manage endorsements')->assertSelected('visibility', 'profile')->assertNoJavaScriptErrors();
});
