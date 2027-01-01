<?php

use App\Enums\LinkType;
use App\Enums\NoticeTopic;
use App\Models\AdminAuditEvent;
use App\Models\ApplicationSubmission;
use App\Models\CandidateProfile;
use App\Models\ContactRequest;
use App\Models\Employer;
use App\Models\JobListing;
use App\Models\PortfolioProject;
use App\Models\ProfileReport;
use App\Models\User;
use App\Notifications\PortalNotice;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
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
    $this->review = fn ($report) => route('admin.profile-reports.review', $report);
    $this->inspect = fn ($report) => route('admin.profile-reports.inspect', $report);
    $this->hide = ['action' => 'hide', 'version' => 1, 'revision' => 1, 'message' => 'Remove customer information', 'note' => 'Internal review only'];
    $this->report = route('candidates.report', $this->profile->handle);
    $this->sample = route('candidates.report', [$this->profile->handle, $this->project]);
    $this->payload = ['revision' => 1, 'part' => 'profile', 'reason' => 'impersonation', 'details' => 'Check <b>this name</b>'];
    $this->photo = ['revision' => 1, 'part' => 'before_photo', 'reason' => 'stolen'];
    $this->inbox = route('admin.profile-reports.index');
});

test('a profile hold survives edits and a release preserves privacy, with a private correction history', function () {
    $this->postJson($this->report, $this->payload)->assertOk();
    $case = ProfileReport::sole();
    $url = ($this->review)($case);
    $this->actingAs($this->admin)->patch($url, $this->hide)->assertSessionHasNoErrors()->assertRedirect();
    expect(CandidateProfile::shared()->exists())->toBeFalse()
        ->and($this->profile->fresh()->visibility)->toBe('public')
        ->and(PortfolioProject::choices($this->candidate))->toBeEmpty();
    $event = $case->events()->sole();
    expect($event->getRawOriginal('message'))->not->toContain('Remove customer')
        ->and($event->getRawOriginal('note'))->not->toContain('Internal');
    $notice = $this->candidate->notifications()->sole();
    expect(json_encode($notice->data))->not->toContain('Internal')->not->toContain('Remove customer');
    $alert = new PortalNotice(NoticeTopic::ContentModeration, $notice->data);
    expect($alert->isActionable($this->candidate))->toBeTrue();
    $this->actingAs($this->owner)->get($this->profile->url())->assertNotFound();
    $this->get(route('candidates.portfolio.photo', [$this->profile->handle, $this->project, $this->project->before_photo]))->assertNotFound();
    $this->actingAs($this->candidate)->get(route('candidate.profile.edit'))->assertOk()->assertSee('Remove customer information')
        ->assertDontSee('Internal review only')->assertDontSee('this name');
    $this->get(route('candidate.profile.preview'))->assertOk();
    $this->get(route('candidate.portfolio.index'))->assertSee('Your profile is on hold');
    $resubmit = route('candidate.corrections.submit', $case);
    $this->postJson($resubmit, ['version' => 2, 'revision' => 1])->assertJsonValidationErrors('message');
    $this->patch(route('candidate.profile.visibility'), ['revision' => 1, 'visibility' => 'private'])->assertSessionHasNoErrors();
    $this->post($resubmit, ['version' => 2, 'revision' => 2, 'message' => 'No longer shared'])->assertSessionHasNoErrors();
    expect($alert->isActionable($this->candidate))->toBeFalse();
    $this->actingAs($this->admin)->get($this->inbox.'?status=submitted')->assertOk()->assertSee('No longer shared')->assertSee('Internal review only');
    $this->post(($this->inspect)($case))->assertSee('made this content private')->assertDontSee('Restoration technician');
    $this->patchJson($url, ['action' => 'restore', 'version' => 2, 'revision' => 1])->assertJsonValidationErrors('version');
    $this->patchJson($url, ['action' => 'close', 'version' => 3])->assertJsonValidationErrors('action');
    $this->patch($url, ['action' => 'restore', 'version' => 3, 'revision' => 2])->assertSessionHasNoErrors();
    expect($case->events()->pluck('action')->all())->toBe(['restore', 'submit', 'hide'])
        ->and($this->profile->fresh()->moderation)->toBeNull()
        ->and($this->profile->fresh()->visibility)->toBe('private')
        ->and(AdminAuditEvent::whereIn('action', ['profile-hidden', 'profile-inspected', 'profile-restored'])->count())->toBe(3);
    $this->get($this->profile->url())->assertNotFound();
});

test('profile holds keep existing conversations available without a profile link and respect later consent changes', function () {
    $contact = ContactRequest::forceCreate([
        'candidate_profile_id' => $this->profile->id, 'employer_id' => $this->company->id, 'sender_id' => $this->owner->id,
        'status' => 'accepted', 'responded_at' => now(), 'introduction' => 'Introduction',
    ]);
    $this->postJson($this->report, $this->payload)->assertOk();
    $this->actingAs($this->admin)->patch(($this->review)(ProfileReport::sole()), $this->hide)->assertSessionHasNoErrors();
    $this->actingAs($this->owner)->get(route('messages.show', $contact))->assertOk()->assertDontSee('View candidate profile');
    $this->get($this->profile->url())->assertNotFound();
    $this->profile->forceFill(['visibility' => 'private'])->save();
    $this->get(route('messages.show', $contact))->assertNotFound();
});

test('a photo hold hides just the reported project from sharing and Quick Apply until explicitly restored', function () {
    Storage::fake('local');
    $photo = $this->project->before_photo;
    Storage::disk('local')->put($this->project->path($photo), UploadedFile::fake()->image('sample.jpg', 200, 200)->get());
    $other = $this->project->replicate();
    $other->title = 'Another sample';
    $other->before_photo = null;
    $other->save();
    $job = JobListing::factory()->published()->remote()->for($this->company)->create(['link_type' => LinkType::OnSite]);
    $entry = ApplicationSubmission::forceCreate([
        'job_listing_id' => $job->id, 'owner_id' => $this->owner->id, 'user_id' => $this->candidate->id,
        'job_title' => $job->title, 'company_name' => $this->company->name,
        'applicant' => ['name' => 'Casey', 'email' => $this->candidate->email, 'experience' => 'Service', 'responses' => []],
    ]);
    $entry->portfolioProjects()->attach($this->project);
    $photoUrl = route('employer.applicants.portfolio.photo', [$entry, $this->project, $photo]);
    $this->postJson($this->sample, $this->photo)->assertOk();
    $case = ProfileReport::sole();
    $this->actingAs($this->admin)->patch(($this->review)($case), $this->hide)->assertSessionHasNoErrors();
    $page = $this->post(($this->inspect)($case))->assertOk()->assertSee('Replaced camshaft')->assertDontSee('Another sample');
    preg_match('/src="([^"]+photos\/before_photo[^"]+)"/', $page->getContent(), $match);
    $signed = html_entity_decode($match[1]);
    $this->get($signed)->assertOk();
    $this->actingAs(User::factory()->create()->assignRole('admin'))->get($signed)->assertForbidden();
    $this->actingAs($this->owner)->get($photoUrl)->assertNotFound();
    $this->get(route('employer.applicants.record', $entry))->assertOk()->assertDontSee('Engine restoration');
    $this->get($this->profile->url())->assertOk()->assertSee('Another sample')->assertDontSee('Engine restoration');
    $this->get(route('candidates.portfolio.photo', [$this->profile->handle, $this->project, $photo]))->assertNotFound();
    $this->actingAs($this->candidate)->get(route('candidate.portfolio.index'))->assertOk()->assertSee('Remove customer information')->assertDontSee('Internal review only');
    $this->get(route('candidate.portfolio.edit', $this->project))->assertOk()->assertSee('Remove customer information');
    expect(PortfolioProject::choices($this->candidate)->modelKeys())->toBe([$other->id]);
    $this->actingAs($this->admin)->patch(($this->review)($case), ['action' => 'restore', 'version' => 2, 'revision' => 1])->assertSessionHasNoErrors();
    $this->get($signed)->assertNotFound();
    $this->actingAs($this->owner)->get($photoUrl)->assertOk();
    $this->get($this->profile->url())->assertSee('Engine restoration');
});

test('a correction can stay visible, requires current revisions and cannot be overridden by a duplicate report', function () {
    $this->postJson($this->sample, $this->photo);
    $this->postJson($this->sample, ['part' => 'project'] + $this->photo);
    [$first,$second] = ProfileReport::orderBy('id')->get();
    $url = ($this->review)($first);
    $this->actingAs($this->admin)->patchJson($url, ['message' => ''] + $this->hide)->assertJsonValidationErrors('message');
    $this->patchJson($url, ['revision' => 3] + $this->hide)->assertJsonValidationErrors('version');
    $this->patch($url, ['action' => 'request'] + $this->hide)->assertSessionHasNoErrors();
    $this->patchJson(($this->review)($second), $this->hide)->assertJsonValidationErrors('action');
    $this->get($this->inbox.'?type=project')->assertSee('Open active review');
    $this->get($this->profile->url())->assertOk()->assertSee('Engine restoration');
    $resubmit = route('candidate.corrections.submit', $first);
    $payload = ['version' => 2, 'revision' => 1, 'message' => 'Removed it'];
    $this->actingAs(User::factory()->create()->assignRole('candidate'))->postJson($resubmit, $payload)->assertNotFound();
    $this->actingAs($this->candidate)->post($resubmit, $payload)->assertSessionHasNoErrors();
    $this->postJson($resubmit, $payload)->assertJsonValidationErrors('version');
    $this->actingAs($this->admin)->patch($url, ['version' => 3, 'message' => 'Also remove the plate number'] + $this->hide)->assertSessionHasNoErrors();
    $this->get($this->inbox.'?status=hidden&type=photo&reason=stolen')->assertSee('Also remove the plate number');
    $this->actingAs($this->candidate)->get(route('candidate.portfolio.index'))->assertSee('Also remove the plate number')->assertDontSee('Remove customer information');
    $this->project->delete();
    $this->actingAs($this->admin)->patch($url, ['action' => 'close', 'version' => 4])->assertSessionHasNoErrors();
    expect($first->fresh()->reviewed_at)->not->toBeNull();
});

test('inspection excludes private history and is restricted to authorized staff without a conflict', function () {
    $this->profile->forceFill(['experience' => [['visible' => false, 'title' => 'Undisclosed job'], ['visible' => true, 'title' => 'Visible job', 'company' => 'Secret shop', 'show_company' => false]]])->save();
    $this->postJson($this->report, $this->payload);
    $case = ProfileReport::sole();
    $url = ($this->inspect)($case);
    $this->candidate->assignRole('admin');
    $this->actingAs($this->candidate)->post($url)->assertNotFound();
    $this->patch(($this->review)($case), $this->hide)->assertNotFound();
    $this->actingAs($this->admin)->post($url)->assertOk()->assertSee('Visible job')->assertDontSee('Secret shop')->assertDontSee('Undisclosed job');
    $this->admin->roles()->first()->revokePermissionTo('users.moderate');
    $this->actingAs($this->admin->fresh())->post($url)->assertForbidden();
});
