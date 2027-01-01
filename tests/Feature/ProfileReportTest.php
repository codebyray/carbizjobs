<?php

use App\Enums\LinkType;
use App\Enums\NoticeTopic;
use App\Models\AdminAuditEvent;
use App\Models\ApplicationSubmission;
use App\Models\CandidateProfile;
use App\Models\Employer;
use App\Models\JobListing;
use App\Models\PortfolioProject;
use App\Models\ProfileReport;
use App\Models\User;
use App\Notifications\PortalNotice;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    $this->candidate = User::factory()->create()->assignRole('candidate');
    $this->profile = CandidateProfile::forceCreate(['user_id' => $this->candidate->id, 'handle' => 'casey-park', 'display_name' => 'Casey Park',
        'headline' => 'Mechanic', 'intro' => 'Restoration technician', 'visibility' => 'public']);
    $this->project = PortfolioProject::forceCreate(['user_id' => $this->candidate->id, 'title' => 'Engine restoration',
        'details' => ['description' => 'Replaced camshaft', 'skills' => [], 'tools' => [], 'completed' => null, 'result' => null],
        'before_photo' => (string) Str::uuid(), 'visibility' => 'profile']);
    $this->admin = User::factory()->create()->assignRole('admin');
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->company = Employer::factory()->active()->for($this->owner)->create();
    $this->report = route('candidates.report', $this->profile->handle);
    $this->sample = route('candidates.report', [$this->profile->handle, $this->project]);
    $this->payload = ['revision' => 1, 'part' => 'profile', 'reason' => 'impersonation', 'details' => 'Check <b>this name</b>'];
    $this->photo = ['revision' => 1, 'part' => 'before_photo', 'reason' => 'stolen'];
    $this->inbox = route('admin.profile-reports.index');
});

test('reports stay private and deduplicate per viewer, target and UTC day', function () {
    $this->actingAs($this->owner);
    $this->postJson($this->report, $this->payload)->assertOk();
    $this->postJson($this->report, $this->payload)->assertJsonPath('message', 'You already reported this item today.');
    $report = ProfileReport::sole();
    expect($report->details)->toBe($this->payload['details'])
        ->and($report->getRawOriginal('details'))->not->toContain('this name')
        ->and($report->getRawOriginal('label'))->not->toContain('Casey')
        ->and($this->admin->notifications()->sole()->data['title'])->toBe('New candidate content report')
        ->and(json_encode($this->admin->notifications()->sole()->data))->not->toContain('this name')
        ->and($this->candidate->notifications()->count())->toBe(0);
    $this->postJson($this->sample, $this->photo)->assertOk();
    $this->postJson($this->sample, ['part' => 'project'] + $this->photo)->assertOk();
    $this->travel(1)->day();
    $this->postJson($this->report, $this->payload)->assertOk();
    expect(ProfileReport::count())->toBe(4);
    $this->get($this->profile->url())->assertOk()->assertSee('Engine restoration')->assertDontSee('this name');
});

test('guests can report public items with a valid reason, photo and revision', function () {
    $this->postJson($this->report, ['reason' => 'other', 'details' => ' '] + $this->payload)->assertJsonValidationErrors('details');
    $this->postJson($this->sample, ['reason' => 'credentials', 'part' => 'after_photo', 'details' => str_repeat('x', 1001)] + $this->photo)
        ->assertJsonValidationErrors(['reason', 'part', 'details']);
    $this->postJson($this->sample, ['revision' => 2] + $this->photo)->assertJsonValidationErrors('revision');
    $this->postJson($this->report, $this->photo)->assertJsonValidationErrors(['part', 'reason']);
    expect(ProfileReport::count())->toBe(0);
    $this->postJson($this->sample, $this->photo)->assertOk();
    $this->postJson($this->sample, $this->photo)->assertJsonPath('message', 'You already reported this item today.');
    $this->postJson($this->sample, $this->photo)->assertTooManyRequests();
    expect(ProfileReport::sole()->part)->toBe('before_photo');
});

test('content ownership, audience and current access are checked at submission', function () {
    $this->actingAs($this->candidate)->get($this->profile->url())->assertDontSee('data-endpoint="'.$this->report.'"', false);
    $this->postJson($this->report, $this->payload)->assertForbidden();
    $this->postJson($this->sample, $this->photo)->assertForbidden();
    $this->project->forceFill(['visibility' => 'employers'])->save();
    $visitor = User::factory()->create()->assignRole('candidate');
    $this->actingAs($visitor)->postJson($this->sample, $this->photo)->assertNotFound();
    $this->profile->forceFill(['visibility' => 'employers'])->save();
    $this->postJson($this->report, $this->payload)->assertNotFound();
    $url = route('employer.profiles.report', [$this->profile->handle, $this->project]);
    $this->actingAs($this->owner)->postJson($url, $this->photo)->assertOk();
    $this->profile->forceFill(['visibility' => 'private'])->save();
    $this->postJson($url, $this->photo)->assertNotFound();
    expect(ProfileReport::count())->toBe(1);
});

test('application-only reporting requires the linked project and the right application reader', function () {
    $job = JobListing::factory()->published()->remote()->for($this->company)->create(['link_type' => LinkType::OnSite]);
    $entry = ApplicationSubmission::forceCreate([
        'job_listing_id' => $job->id, 'owner_id' => $this->owner->id, 'user_id' => $this->candidate->id,
        'job_title' => $job->title, 'company_name' => $this->company->name,
        'applicant' => ['name' => 'Casey', 'email' => $this->candidate->email, 'experience' => 'Service', 'responses' => []],
    ]);
    $entry->portfolioProjects()->attach($this->project);
    $url = route('employer.applicants.portfolio.report', [$entry, $this->project]);
    $other = User::factory()->create()->assignRole('employer');
    $this->actingAs($other)->postJson($url, $this->photo)->assertNotFound();
    $this->actingAs($this->owner)->get(route('employer.applicants.record', $entry))->assertOk()->assertSee($url)->assertDontSee($this->profile->handle);
    $this->postJson($url, $this->photo)->assertOk();
    $entry->portfolioProjects()->detach();
    $this->postJson($url, $this->photo)->assertNotFound();
    expect(ProfileReport::sole()->portfolio_project_id)->toBe($this->project->id);
});

test('only moderators can triage, with escaped details and an idempotent audit event', function () {
    $this->postJson($this->report, $this->payload)->assertOk();
    $report = ProfileReport::sole();
    $review = route('admin.profile-reports.review', $report);
    $notice = new PortalNotice(NoticeTopic::ProfileReports, $this->admin->notifications()->sole()->data);
    expect($notice->isActionable($this->admin))->toBeTrue();
    $this->actingAs($this->admin)->get($this->inbox)->assertOk()->assertSee($this->payload['details'])->assertDontSee('<b>this name</b>', false);
    $this->patch($review)->assertRedirect($this->inbox);
    $this->patch($review)->assertRedirect($this->inbox);
    expect($notice->isActionable($this->admin))->toBeFalse();
    $this->get($this->inbox)->assertDontSee('this name');
    $this->get($this->inbox.'?reviewed=1')->assertSee('this name');
    expect(AdminAuditEvent::where('action', 'profile-report-reviewed')->sole()->subject->is($report))->toBeTrue()
        ->and($report->refresh()->reviewed_by)->toBe($this->admin->id)
        ->and($this->profile->refresh()->visibility)->toBe('public');
    $this->admin->roles()->first()->revokePermissionTo('users.moderate');
    $this->actingAs($this->admin->fresh())->get($this->inbox)->assertForbidden();
    $this->patch($review)->assertForbidden();
});

test('moderators cannot see or review reports of their own work', function () {
    $this->candidate->assignRole('admin');
    $this->postJson($this->sample, $this->photo)->assertOk();
    $report = ProfileReport::sole();
    expect($this->candidate->notifications()->count())->toBe(0);
    $this->actingAs($this->candidate)->get($this->inbox.'?report='.$report->id)->assertDontSee('Engine restoration');
    $this->patch(route('admin.profile-reports.review', $report))->assertNotFound();
    $this->project->delete();
    $this->actingAs($this->admin)->get($this->inbox)->assertSee('Removed')->assertDontSee('View public project');
});
