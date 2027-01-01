<?php

use App\Enums\NoticeTopic;
use App\Models\AdminAuditEvent;
use App\Models\CandidateProfile;
use App\Models\ContactRequest;
use App\Models\ContentDispute;
use App\Models\Employer;
use App\Models\PortfolioProject;
use App\Models\ProfileReport;
use App\Models\SkillEndorsement;
use App\Models\User;
use App\Notifications\PortalNotice;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    $this->candidate = User::factory()->create()->assignRole('candidate');
    $this->profile = CandidateProfile::forceCreate(['user_id' => $this->candidate->id, 'handle' => 'casey-park', 'display_name' => 'Casey Park',
        'headline' => 'Mechanic', 'intro' => 'Restoration technician', 'skills' => 'Brakes', 'visibility' => 'public']);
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
    $this->statement = ['message' => 'My original work appeared in the shop journal.'];
    $this->decision = ['decision' => 'accepted', 'version' => 1, 'revision' => 1, 'report_version' => 2, 'message' => 'The review supports your statement.'];
    $this->queue = route('admin.disputes.index');
    $this->mine = route('disputes.index');
});

test('appeals are private, versioned, and can restore a hold without changing the profile audience', function () {
    $this->postJson($this->report, $this->payload)->assertOk();
    $report = ProfileReport::sole();
    $review = ($this->review)($report);
    $this->actingAs($this->admin)->patch($review, $this->hide)->assertSessionHasNoErrors();
    $appeal = route('disputes.appeal', $report);
    $payload = ['version' => 2] + $this->statement;
    $this->actingAs(User::factory()->create()->assignRole('candidate'))->postJson($appeal, $payload)->assertNotFound();
    $this->actingAs($this->candidate)->postJson($appeal, ['version' => 1] + $payload)->assertJsonValidationErrors('version');
    $this->post($appeal, $payload)->assertSessionHasNoErrors()->assertRedirect();
    $this->postJson($appeal, $payload)->assertJsonValidationErrors('message');
    $case = ContentDispute::sole();
    $url = route('admin.disputes.review', $case);
    $reply = route('disputes.reply', $case);
    expect($case->getRawOriginal('history'))->not->toContain('shop journal')
        ->and($report->fresh()->hidden_at)->not->toBeNull();
    $this->get($this->mine)->assertOk()->assertSee('shop journal')->assertDontSee('Internal review only');
    $this->get(route('candidate.profile.edit'))->assertOk()->assertSee('View appeal');
    $this->actingAs($this->owner)->get($this->mine.'?case='.$case->id)->assertOk()->assertDontSee('shop journal');
    $this->patchJson($url, $this->decision)->assertForbidden();
    $this->actingAs($this->admin)->get($this->queue)->assertOk()->assertSee('shop journal');
    $this->post(($this->inspect)($report))->assertOk()->assertSee('Review dispute')->assertDontSee('Lift hold');
    $this->patchJson($review, ['action' => 'restore', 'revision' => 1, 'version' => 2])->assertJsonValidationErrors('action');
    $this->patch($url, ['decision' => 'waiting', 'message' => 'Which issue was that?'] + $this->decision)->assertSessionHasNoErrors();
    $notice = $this->candidate->notifications()->where('topic', NoticeTopic::Disputes->value)->sole();
    $alert = new PortalNotice(NoticeTopic::Disputes, $notice->data);
    expect($alert->isActionable($this->candidate))->toBeTrue()
        ->and(json_encode($notice->data))->not->toContain('Which issue');
    $response = ['message' => 'The April issue, page 15.', 'version' => 2];
    $this->actingAs($this->owner)->postJson($reply, $response)->assertNotFound();
    $this->actingAs($this->candidate)->post($reply, $response)->assertSessionHasNoErrors();
    $this->postJson($reply, $response)->assertJsonValidationErrors('version');
    expect($alert->isActionable($this->candidate))->toBeFalse();
    $this->profile->forceFill(['visibility' => 'private'])->save();
    $this->actingAs($this->admin)->patchJson($url, $this->decision)->assertJsonValidationErrors('version');
    $this->patch($url, ['version' => 3] + $this->decision)->assertSessionHasNoErrors();
    $this->patchJson($url, ['version' => 4] + $this->decision)->assertJsonValidationErrors('version');
    expect($case->refresh()->history)->toHaveCount(4)
        ->and($case->resolved_by)->toBe($this->admin->id)
        ->and($this->profile->fresh()->moderation)->toBeNull()
        ->and($this->profile->fresh()->visibility)->toBe('private')
        ->and(AdminAuditEvent::where('action', 'dispute-accepted')->sole()->subject->is($case))->toBeTrue();
    $this->get(route('admin.audit.index', ['subject' => 'dispute:'.$case->id]))->assertOk()->assertSee('Dispute accepted')->assertDontSee('shop journal');
    $this->actingAs($this->candidate)->get($this->mine.'?status=resolved')->assertSee('The review supports');
});

test('only verified claimants can open ownership cases and acceptance follows standard project moderation', function () {
    $payload = $this->photo + ['claim' => 1, 'details' => 'These photos belong to my garage.'];
    $this->postJson($this->sample, $payload)->assertForbidden();
    $this->actingAs($this->owner)->postJson($this->sample, ['details' => 'Mine'] + $payload)->assertJsonValidationErrors('details');
    $this->postJson($this->sample, $payload)->assertOk();
    $this->postJson($this->sample, $payload)->assertJsonValidationErrors('message');
    $case = ContentDispute::sole();
    $report = ProfileReport::sole();
    $url = route('admin.disputes.review', $case);
    $data = ['report_version' => 1] + $this->decision;
    expect($report->details)->toBeNull()->and($this->project->fresh()->moderation)->toBeNull();
    $this->owner->assignRole('admin');
    $this->get($this->queue)->assertOk()->assertDontSee('my garage');
    $this->patchJson($url, $data)->assertNotFound();
    $this->actingAs($this->admin)->patchJson($url, ['revision' => 2] + $data)->assertJsonValidationErrors('version');
    expect($case->refresh()->resolved_at)->toBeNull();
    $this->patch($url, $data)->assertSessionHasNoErrors();
    expect($this->project->fresh()->moderation->hidden_at)->not->toBeNull();
    $this->actingAs($this->candidate)->get(route('candidate.portfolio.index'))->assertOk()->assertSee('Appeal decision')->assertDontSee('my garage');
    $this->post(route('disputes.appeal', $report), ['version' => 2] + $this->statement)->assertSessionHasNoErrors();
    $appeal = ContentDispute::where('kind', 'appeal')->sole();
    expect($this->owner->notifications()->where('topic', NoticeTopic::DisputeQueue->value)->exists())->toBeFalse();
    $this->actingAs($this->owner)->get($this->queue)->assertDontSee('shop journal');
    $this->actingAs($this->admin)->patch(route('admin.disputes.review', $appeal), ['decision' => 'declined'] + $this->decision)->assertSessionHasNoErrors();
    expect($this->project->fresh()->moderation->hidden_at)->not->toBeNull();
});

test('either endorsement party can dispute privately and only an accepted case removes it', function (bool $fromCandidate) {
    $contact = ContactRequest::forceCreate(['candidate_profile_id' => $this->profile->id, 'employer_id' => $this->company->id, 'sender_id' => $this->owner->id, 'status' => 'accepted', 'introduction' => 'Interested in your work.']);
    $row = SkillEndorsement::forceCreate(['contact_request_id' => $contact->id, 'skill_key' => SkillEndorsement::keyFor('Brakes'), 'status' => 'endorsed', 'visibility' => 'profile', 'basis' => 'work', 'responded_at' => now()]);
    $url = route('disputes.endorsement', $row);
    $user = $fromCandidate ? $this->candidate : $this->owner;
    $other = $fromCandidate ? $this->owner : $this->candidate;
    $this->actingAs(User::factory()->create()->assignRole('employer'))->postJson($url, $this->statement)->assertNotFound();
    $this->actingAs($user)->post($url, $this->statement)->assertSessionHasNoErrors();
    $this->get(route($fromCandidate ? 'candidate.endorsements.index' : 'employer.endorsements.index'))->assertOk()->assertSee('View dispute');
    $this->actingAs($other)->get($this->mine)->assertDontSee('shop journal');
    $case = ContentDispute::sole();
    expect($row->refresh()->status)->toBe('endorsed');
    $this->actingAs($this->admin)->get($this->queue)->assertOk()->assertSee($this->company->name)->assertSee('Brakes');
    $row->forceFill(['visibility' => 'private'])->save();
    $this->get($this->queue)->assertOk()->assertDontSee('Brakes');
    $this->patch(route('admin.disputes.review', $case), $this->decision)->assertSessionHasNoErrors();
    expect($row->refresh()->status)->toBe('removed')->and($row->visibility)->toBe('private');
    $notice = $other->notifications()->where('topic', NoticeTopic::Endorsements->value)->sole();
    expect((new PortalNotice(NoticeTopic::Endorsements, $notice->data))->isActionable($other))->toBeTrue()
        ->and(json_encode($notice->data))->not->toContain('shop journal');
})->with([true, false]);
