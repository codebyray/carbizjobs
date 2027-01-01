<?php

use App\Models\CandidateProfile;
use App\Models\ContentDispute;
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

test('a candidate appeals a project hold from the correction notice on mobile', function () {
    $this->actingAs(User::factory()->create()->assignRole('admin'))
        ->patch(route('admin.profile-reports.review', $this->case), ['action' => 'hide', 'revision' => 1, 'version' => 1,
            'message' => 'Explain the work you performed.', 'note' => 'Internal staff details'])->assertSessionHasNoErrors();
    $this->actingAs($this->candidate);
    visit(route('candidate.portfolio.index', absolute: false))->on()->mobile()
        ->click('Appeal decision')->fill('details[open] textarea[name=message]', 'I rebuilt this engine myself.')
        ->press('Submit appeal')->assertSeeIn('#admin-confirm-subject', 'Send this statement')
        ->click('.account-dialog[aria-labelledby=admin-confirm-title] footer .primary')
        ->assertSee('I rebuilt this engine myself.')->assertSee('Awaiting review')->assertDontSee('Internal staff details')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')->assertNoJavaScriptErrors();
    expect(ContentDispute::sole()->kind)->toBe('appeal');
});

test('members can file an ownership claim through the project report dialog', function () {
    $this->actingAs(User::factory()->create()->assignRole('candidate'));
    visit('/candidates/@casey-park')->on()->mobile()
        ->click('[data-kind="project"][data-endpoint]')->assertSeeIn('#profile-report-subject', 'Engine restoration')
        ->select('#profile-report select[name="reason"]', 'stolen')
        ->click('#profile-report [name=claim]')->fill('#profile-report textarea', 'I created this project for the local club.')
        ->press('File ownership claim')->assertSeeIn('.portal-toast', 'Ownership claim filed')
        ->assertMissing('#profile-report[open]')->assertNoJavaScriptErrors();
    expect(ContentDispute::sole()->kind)->toBe('ownership');
});

test('a moderator can inspect and close a case in the review queue', function () {
    $this->actingAs(User::factory()->create()->assignRole('candidate'))
        ->postJson(route('candidates.report', [$this->profile->handle, $this->project]), [
            'claim' => 1, 'revision' => 1, 'part' => 'project', 'reason' => 'stolen', 'details' => 'I created this project for the local club.',
        ])->assertOk();
    $this->actingAs(User::factory()->create()->assignRole('admin'));
    visit(route('admin.disputes.index', absolute: false))->on()->mobile()
        ->assertSee('I created this project')->press('Review content')->assertSeeIn('#profile-review', 'Replaced camshaft')
        ->click('#profile-review [data-cancel]')->select('decision', 'closed')
        ->fill('message', 'The issue has been resolved.')
        ->press('Send response')->assertSeeIn('#admin-confirm-subject', 'Send this response')
        ->click('.account-dialog[aria-labelledby=admin-confirm-title] footer .primary')
        ->assertSee('Closed without action')->assertSee('The issue has been resolved.')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')->assertNoJavaScriptErrors();
    expect(ContentDispute::sole()->resolved_at)->not->toBeNull();
});
