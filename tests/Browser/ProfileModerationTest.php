<?php

use App\Models\CandidateProfile;
use App\Models\PortfolioProject;
use App\Models\ProfileReport;
use App\Models\User;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->candidate = User::factory()->create()->assignRole('candidate');
    $this->profile = CandidateProfile::forceCreate(['user_id' => $this->candidate->id, 'handle' => 'casey-park', 'display_name' => 'Casey Park',
        'headline' => 'Mechanic', 'intro' => 'Restoration technician', 'visibility' => 'public']);
    $this->project = PortfolioProject::forceCreate(['user_id' => $this->candidate->id, 'title' => 'Engine restoration',
        'details' => ['description' => 'Replaced camshaft', 'skills' => [], 'tools' => [], 'completed' => null, 'result' => null],
        'visibility' => 'profile']);
    $this->case = ProfileReport::create(['report_key' => Str::random(64), 'candidate_profile_id' => $this->profile->id,
        'portfolio_project_id' => $this->project->id, 'label' => 'Engine restoration', 'revision' => 1, 'part' => 'project', 'reason' => 'misrepresented']);
});

test('moderators inspect and confirm a project hold on mobile and lift it from the hidden queue', function () {
    $this->actingAs(User::factory()->create()->assignRole('admin'));
    $queue = route('admin.profile-reports.index', absolute: false);
    visit($queue)->on()->mobile()->assertSee('Content moderation')
        ->press('Review content')->assertSeeIn('#profile-review', 'Replaced camshaft')
        ->fill('#profile-review textarea[name="message"]', 'Correct the project attribution.')
        ->fill('#profile-review textarea[name="note"]', 'Private staff context')
        ->press('Hide project')->assertSeeIn('#admin-confirm-subject', 'Hide this project')
        ->click('.account-dialog[aria-labelledby=admin-confirm-title] footer .primary')
        ->assertSee('Content hidden and corrections requested.')
        ->click('Hidden · 1')->assertSee('Waiting for candidate')
        ->click('[data-decision-history]')->assertSee('Private staff context')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->press('Review content')->assertSeeIn('#profile-review', 'Correct the project attribution.')
        ->press('Lift hold')->assertSeeIn('#admin-confirm-subject', 'Lift the hold')
        ->click('.account-dialog[aria-labelledby=admin-confirm-title] footer .primary')
        ->assertSee('Hold lifted.')->assertNoJavaScriptErrors();
    expect($this->case->refresh()->reviewed_at)->not->toBeNull();
});

test('a candidate can respond privately without lifting a project hold', function () {
    $this->actingAs(User::factory()->create()->assignRole('admin'))
        ->patch(route('admin.profile-reports.review', $this->case), ['action' => 'hide', 'revision' => 1, 'version' => 1,
            'message' => 'Explain the work you performed.', 'note' => 'Internal staff details'])->assertSessionHasNoErrors();
    $this->actingAs($this->candidate);
    visit(route('candidate.portfolio.index', absolute: false))->on()->mobile()
        ->assertSee('Temporarily hidden')->assertDontSee('Internal staff details')
        ->fill('[aria-label="Requested corrections"] > form textarea[name="message"]', 'I replaced the camshaft.')
        ->press('Send for review')->assertSeeIn('#admin-confirm-subject', 'Send the saved version')
        ->click('.account-dialog[aria-labelledby=admin-confirm-title] footer .primary')
        ->assertSee('Awaiting review')->assertDontSee('Send for review')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')->assertNoJavaScriptErrors();
    expect($this->project->fresh()->moderation->hidden_at)->not->toBeNull();
});
