<?php

use App\Jobs\DeliverNotice;
use App\Models\CandidateProfile;
use App\Models\ContactRequest;
use App\Models\Employer;
use App\Models\HiringMember;
use App\Models\Interview;
use App\Models\JobListing;
use App\Models\PipelineEntry;
use App\Models\User;
use App\Services\RecruitingReminders;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->other = User::factory()->create()->assignRole('employer');
    $this->company = Employer::factory()->active()->for($this->owner)->create(['name' => 'Summit Motors']);
    $this->remote = ['workplace' => 'remote', 'city' => null, 'state_code' => null, 'zip_code' => null];
    $this->job = JobListing::factory()->published()->for($this->company)->create($this->remote);
    $this->candidate = User::factory()->create()->assignRole('candidate');
    $this->profile = CandidateProfile::forceCreate([
        'user_id' => $this->candidate->id, 'handle' => 'sam-hill', 'display_name' => 'Sam Hill', 'headline' => 'Mechanic',
        'skills' => 'Diesel', 'visibility' => 'employers', 'intro' => 'Experienced mechanic',
    ]);
    $this->saved = $this->owner->savedCandidates()->create(['candidate_profile_id' => $this->profile->id]);
    $this->index = route('employer.pipeline.index');
    $this->data = ['job_listing_id' => $this->job->id, 'candidate_profile_id' => $this->profile->id, 'stage' => 'shortlisted', 'note' => 'Level two diagnostics'];
    $this->create = function () {
        $this->actingAs($this->owner)->postJson($this->index, $this->data)->assertCreated();
        $card = PipelineEntry::sole();
        $this->url = route('employer.pipeline.show', $card);

        return $card;
    };

    $this->teams = route('employer.teams.index');
    $this->inviteUrl = route('employer.teams.invite', $this->company);
    $this->report = route('employer.analytics.recruiting', ['company' => $this->company->id]);
    $this->invite = function (string $role = 'viewer', bool $accept = true) {
        $this->actingAs($this->owner)->post($this->inviteUrl, ['email' => $this->other->email, 'role' => $role])->assertSessionHasNoErrors()->assertRedirect();
        $member = HiringMember::sole();
        if ($accept) {
            $this->actingAs($this->other)->post(route('employer.teams.accept', $member))->assertRedirect()->assertSessionHasNoErrors();
        }

        return $member;
    };
});

test('collaboration task handoffs respect current roles, card boundaries and stale updates', function () {
    $card = ($this->create)();
    $seat = ($this->invite)();
    $url = route('employer.pipeline.collaboration', $card);
    $payload = ['kind' => 'task', 'revision' => 1, 'assignee' => $this->other->id,
        'title' => 'Review credentials', 'due_on' => now()->addDay()->toDateString()];
    $this->actingAs($this->owner)->post($url, $payload)->assertNotFound();
    $this->post($url, ['assignee' => $this->owner->id] + $payload)->assertSessionHasNoErrors();
    $task = $card->tasks()->sole();
    $update = route('employer.pipeline.tasks.update', [$card, $task]);
    $this->patch(route('employer.teams.role', $seat), ['role' => 'recruiter'])->assertRedirect();
    $this->patch($update, ['revision' => 1, 'action' => 'reassigned', 'assignee' => $this->other->id])->assertSessionHasNoErrors();
    expect($task->refresh()->assignee_id)->toBe($this->other->id);
    $job = JobListing::factory()->published()->for($this->company)->create($this->remote);
    $different = PipelineEntry::forceCreate(['employer_id' => $this->company->id, 'user_id' => $this->owner->id,
        'job_listing_id' => $job->id, 'candidate_profile_id' => $this->profile->id, 'stage' => 'interested']);
    $this->patch(route('employer.pipeline.tasks.update', [$different, $task]), ['revision' => 2, 'action' => 'completed'])->assertNotFound();
    $this->patch(route('employer.teams.role', $seat), ['role' => 'viewer'])->assertRedirect();
    expect($task->refresh()->assignee_id)->toBe($this->owner->id);
    $this->patch($update, ['revision' => 2, 'action' => 'completed'])->assertSessionHasErrors('revision');
    $this->patch($update, ['revision' => 3, 'action' => 'cancelled'])->assertSessionHasNoErrors();
    expect($task->refresh()->status)->toBe('cancelled');
    $this->get(route('employer.pipeline.record', $card).'?tab=activity&type=tasks')
        ->assertSee('Task cancelled')->assertSee('Task reassigned to '.$this->owner->name);
});

test('collaboration mentions are limited to current readers and never send the note or grant access', function () {
    $card = ($this->create)();
    $seat = ($this->invite)('viewer', false);
    $url = route('employer.pipeline.record', $card).'?tab=team';
    $share = route('employer.pipeline.collaboration', $card);
    $note = ['revision' => 1, 'kind' => 'note', 'body' => 'Ask about scan tools', 'mentions' => [$this->other->id]];
    $this->actingAs($this->owner)->post($share, $note)->assertNotFound();
    $this->actingAs($this->other)->post(route('employer.teams.accept', $seat))->assertRedirect();
    $this->actingAs($this->owner)->post($share, ['mentions' => [$this->other->id, $this->candidate->id]] + $note)->assertNotFound();
    $this->post($share, $note)->assertRedirect($url)->assertSessionHasNoErrors();
    $this->post($share, $note)->assertSessionHasErrors('revision');
    $activity = $card->activities()->where('team_note', true)->sole();
    expect($activity->getRawOriginal('note'))->not->toContain($note['body']);
    $notice = $this->other->notifications()->where('data->context->mention', $activity->id)->sole();
    expect(json_encode($notice->data))->not->toContain('Sam Hill', $note['body']);
    $this->actingAs($this->other)->get($url)->assertOk()->assertSee($note['body'])->assertSee('@'.$this->other->name)
        ->assertSee('read-only access')->assertDontSee('Share note')->assertDontSee('Level two diagnostics');
    $this->get(route('employer.pipeline.record', $notice->data['parameters']))->assertOk()->assertSee($note['body']);
    $this->post($share, ['revision' => 2] + $note)->assertNotFound();
    $this->get(route('employer.pipeline.record', $card).'?tab=activity&type=team')->assertOk()->assertSee('@'.$this->other->name);
    $this->delete(route('employer.teams.remove', $seat))->assertRedirect();
    $this->get($url)->assertNotFound();
    (new DeliverNotice($notice->id))->handle();
    expect($notice->fresh()->mail_status)->toBe('skipped');
});

test('collaboration tasks appear in the assignee action center and completion preserves history', function () {
    $card = ($this->create)();
    ($this->invite)('recruiter');
    $share = route('employer.pipeline.collaboration', $card);
    $payload = ['kind' => 'task', 'revision' => 1, 'assignee' => $this->other->id,
        'title' => 'Check technical assessment', 'due_on' => now()->addDays(2)->toDateString()];
    $this->actingAs($this->owner)->post($share, ['due_on' => '2020-01-01'] + $payload)->assertSessionHasErrors('due_on');
    $this->post($share, $payload)->assertRedirect()->assertSessionHasNoErrors();
    $task = $card->tasks()->sole();
    expect($task->getRawOriginal('title'))->not->toContain($payload['title']);
    $notice = $this->other->notifications()->where('data->context->task', $task->id)->sole();
    expect(json_encode($notice->data))->not->toContain($payload['title']);
    $url = route('employer.pipeline.tasks.update', [$card, $task]);
    $center = route('employer.actions.index', ['kind' => 'task']);
    $this->get($center)->assertOk()->assertDontSee($payload['title']);
    $this->actingAs($this->other)->get($center)->assertOk()->assertSee($payload['title'])->assertSee('Sam Hill');
    $this->get(route('employer.pipeline.record', $card).'?tab=team')->assertOk()->assertSee('Complete task')->assertDontSee('Cancel task');
    $this->patch($url, ['action' => 'cancelled', 'revision' => 1])->assertForbidden();
    $this->patch($url, ['action' => 'completed', 'revision' => 1])->assertRedirect()->assertSessionHasNoErrors();
    $this->patch($url, ['action' => 'completed', 'revision' => 1])->assertSessionHasErrors('revision');
    $this->get($center)->assertDontSee($payload['title']);
    $this->get(route('employer.pipeline.record', $card).'?tab=activity&type=tasks')->assertOk()
        ->assertSeeInOrder(['Task completed', 'Task assigned to'])->assertSee($payload['title']);
    $this->get($this->url)->assertOk()->assertSee('Task completed');
    (new DeliverNotice($notice->id))->handle();
    expect($notice->fresh()->mail_status)->toBe('skipped')->and($card->fresh()->assigned_to)->toBeNull();
});

test('collaboration evaluations keep each reviewer’s latest opinion and preserve earlier feedback without a decision', function () {
    $card = ($this->create)();
    ($this->invite)('recruiter');
    $share = route('employer.pipeline.collaboration', $card);
    $data = ['kind' => 'evaluation', 'recommendation' => 'discuss', 'body' => 'Check welding experience'];
    $this->post($share, ['revision' => 1] + $data)->assertSessionHasNoErrors();
    $this->post($share, ['revision' => 2, 'recommendation' => 'advance', 'body' => 'Passed welding test'] + $data)->assertSessionHasNoErrors();
    $this->actingAs($this->owner)->post($share, ['revision' => 3, 'body' => 'Awaiting references'] + $data)->assertSessionHasNoErrors();
    $url = route('employer.pipeline.record', $card);
    $this->get($url.'?tab=team')->assertOk()->assertSee('Passed welding test')->assertSee('Awaiting references')
        ->assertDontSee('Check welding experience')->assertDontSee('Level two diagnostics');
    $this->get($url.'?tab=activity&type=evaluations')->assertOk()->assertSee('Check welding experience')->assertSee('Evaluation · Advance');
    $this->get($url.'?tab=activity&type=team')->assertOk()->assertDontSee('Passed welding test');
    expect($card->fresh()->stage->value)->toBe('shortlisted')->and($this->candidate->notifications()->count())->toBe(0);
});

test('only the invited verified employer may accept before expiration and stale mail is skipped', function () {
    $this->get($this->teams)->assertRedirect();
    $this->actingAs($this->candidate)->get($this->teams)->assertForbidden();
    $this->actingAs($this->owner)->get($this->teams)->assertOk()->assertSee('Invite a teammate')->assertSee('Summit Motors');
    foreach ([$this->owner, $this->candidate, User::factory()->unverified()->create()->assignRole('employer')] as $invalid) {
        $this->postJson($this->inviteUrl, ['email' => $invalid->email, 'role' => 'viewer'])->assertJsonValidationErrors('email');
    }
    $this->postJson($this->inviteUrl, ['email' => $this->other->email, 'role' => 'owner'])->assertJsonValidationErrors('role');
    $invite = ($this->invite)('viewer', false);
    $notice = $this->other->notifications()->where('topic', 'hiring_team')->sole();
    $this->postJson($this->inviteUrl, ['email' => $this->other->email, 'role' => 'recruiter'])->assertJsonValidationErrors('email');
    $this->post(route('employer.teams.accept', $invite))->assertNotFound();
    $this->actingAs($this->other)->get($this->teams)->assertOk()->assertSee('Accept invitation');
    $this->get($this->report)->assertNotFound();
    $this->travel(8)->days();
    $this->post(route('employer.teams.accept', $invite))->assertNotFound();
    (new DeliverNotice($notice->id))->handle();
    expect($notice->fresh()->mail_status)->toBe('skipped');
    $again = ($this->invite)('viewer', false);
    expect($again->id)->not->toBe($invite->id);
    $this->actingAs($this->other)->delete(route('employer.teams.remove', $again))->assertRedirect();
    expect(HiringMember::count())->toBe(0);
});

test('viewers can read a shared company pipeline and aggregate report without accessing private data or other companies', function () {
    $card = ($this->create)();
    $second = Employer::factory()->active()->for($this->owner)->create(['name' => 'Secret dealership']);
    $thread = ContactRequest::forceCreate(['candidate_profile_id' => $this->profile->id, 'employer_id' => $this->company->id,
        'sender_id' => $this->owner->id, 'status' => 'accepted', 'responded_at' => now(), 'introduction' => 'Private intro']);
    $interview = Interview::forceCreate(['contact_request_id' => $thread->id, 'job_listing_id' => $this->job->id, 'pipeline_entry_id' => $card->id,
        'timezone' => 'America/Denver', 'duration' => 45, 'format' => 'phone', 'location' => 'Private number', 'slots' => [],
        'active_until' => now()->addDay(), 'status' => 'confirmed', 'starts_at' => now()->addHour()]);
    $seat = ($this->invite)();
    $this->get($this->index)->assertOk()->assertSee('Sam Hill')->assertDontSee('Secret dealership')->assertDontSee('1 note')->assertDontSee('data-stage-select');
    $this->get($this->index.'?company='.$second->id)->assertNotFound();
    $this->get($this->url)->assertOk()->assertDontSee('Level two diagnostics')->assertDontSee('data-note')->assertDontSee('data-remove')->assertDontSee('Schedule interview');
    $this->get($this->profile->url())->assertOk();
    expect(CandidateProfile::visibleTo($this->other)->count())->toBe(0);
    $this->get(route('messages.show', $thread))->assertNotFound();
    $this->get(route('interviews.show', $interview))->assertNotFound();
    $page = $this->get($this->report)->assertOk()->assertDontSee('Secret dealership')->assertDontSee('Private number')->assertDontSee('Sam Hill');
    expect($page->viewData('totals'))->toMatchArray(['entries' => 1, 'accepted' => 1]);
    $this->get(route('employer.analytics', ['company' => $this->company->id]))->assertNotFound();
    $this->postJson($this->inviteUrl, ['email' => $this->owner->email, 'role' => 'viewer'])->assertNotFound();
    $this->patchJson(route('employer.teams.role', $seat), ['role' => 'recruiter'])->assertNotFound();
    $this->patchJson($this->url, ['revision' => 1, 'stage' => 'hired'])->assertNotFound();
    $this->postJson($this->index, $this->data)->assertNotFound();
    $this->deleteJson($this->url, ['revision' => 1])->assertNotFound();
    $this->delete(route('employer.teams.remove', $seat))->assertRedirect();
    $this->get($this->url)->assertNotFound();
    $this->get($this->profile->url())->assertNotFound();
});

test('recruiters collaborate with attributed encrypted notes and conflict protection while retaining private notes', function () {
    $card = ($this->create)();
    $seat = ($this->invite)('recruiter');
    $this->get($this->teams)->assertOk()->assertSee('Open pipeline');
    $this->get($this->url)->assertOk()->assertSee('Note visibility')->assertDontSee('Level two diagnostics');
    $this->patchJson($this->url, ['revision' => 1, 'note' => 'Team observation', 'team_note' => 1])->assertOk();
    $this->patchJson($this->url, ['revision' => 2, 'note' => 'Recruiter only', 'team_note' => 0])->assertOk();
    $this->patchJson($this->url, ['revision' => 3, 'stage' => 'interested'])->assertOk();
    $this->get($this->url)->assertSee('Recruiter only')->assertSee('Team observation');
    $this->deleteJson($this->url, ['revision' => 4])->assertForbidden();
    $this->actingAs($this->owner)->get($this->url)->assertSee('Team observation')->assertSee($this->other->name)->assertSee('Level two diagnostics')->assertDontSee('Recruiter only');
    $this->patchJson($this->url, ['revision' => 1, 'stage' => 'rejected'])->assertJsonValidationErrors('revision');
    expect(DB::table('pipeline_activities')->whereNotNull('note')->pluck('note')->implode(' '))->not->toContain('Team observation');
    $this->get($this->teams)->assertOk()->assertSee('Remove');
    $this->delete(route('employer.teams.remove', $seat))->assertRedirect();
    $this->actingAs($this->other)->patchJson($this->url, ['revision' => 4, 'stage' => 'hired'])->assertNotFound();
    $this->get($this->report)->assertNotFound();
});

test('only accepted recruiters at this company can be assigned and notified and demotion releases assignments', function () {
    $this->travelTo(now('America/New_York')->addDay()->setTime(12, 0)->utc());
    $card = ($this->create)();
    $seat = ($this->invite)('viewer');
    $url = route('employer.pipeline.assign', $card);
    $this->actingAs($this->owner)->patchJson($url, ['revision' => 1, 'assigned_to' => $this->other->id])->assertNotFound();
    $this->patch(route('employer.teams.role', $seat), ['role' => 'recruiter'])->assertRedirect();
    $this->patchJson($url, ['revision' => 1, 'assigned_to' => $this->other->id])->assertOk();
    $this->actingAs($this->other)->get($this->index.'?mine=1')->assertOk()->assertSee('Assigned to you');
    $this->patchJson(route('employer.pipeline.follow-up', $card), ['revision' => 2, 'action' => 'schedule', 'follow_up_on' => now('America/New_York')->toDateString()])->assertOk();
    expect(app(RecruitingReminders::class)->run())->toBe(2);
    $notice = $this->other->notifications()->where('topic', 'recruiting_follow_up')->sole();
    $this->actingAs($this->owner)->patch(route('employer.teams.role', $seat), ['role' => 'viewer'])->assertRedirect();
    expect($card->fresh()->assigned_to)->toBeNull();
    $this->actingAs($this->other)->patchJson($this->url, ['revision' => 4, 'stage' => 'hired'])->assertNotFound();
    $this->get($this->url)->assertOk()->assertDontSee('data-note')->assertSee('Assignment cleared');
    (new DeliverNotice($notice->id))->handle();
    expect($notice->fresh()->mail_status)->toBe('skipped');
});

test('recruiter adds from their own shortlist and the company retains ownership after they leave', function () {
    $this->profile->forceFill(['visibility' => 'public'])->save();
    $this->other->savedCandidates()->create(['candidate_profile_id' => $this->profile->id]);
    $seat = ($this->invite)('recruiter');
    $this->postJson($this->index, $this->data)->assertCreated();
    $card = PipelineEntry::sole();
    expect($card->user_id)->toBe($this->owner->id);
    $this->delete(route('employer.teams.remove', $seat))->assertRedirect();
    $this->actingAs($this->owner)->get(route('employer.pipeline.show', $card))->assertOk()->assertSee('Sam Hill')->assertDontSee('Level two diagnostics');
});

test('sharing stops on privacy changes, suspension or transfer and never grants another company', function () {
    ($this->create)();
    ($this->invite)('recruiter');
    foreach ([[$this->profile, 'visibility', 'private'], [$this->company, 'status', 'suspended'], [$this->owner, 'status', 'suspended'], [$this->company, 'user_id', $this->candidate->id]] as [$model,$key,$value]) {
        $original = $model->$key;
        $model->forceFill([$key => $value])->save();
        $this->get($this->url)->assertNotFound();
        $this->get($this->index)->assertOk()->assertDontSee('Sam Hill');
        $model->forceFill([$key => $original])->save();
    }
});

test('assignments cannot cross company boundaries and the wrong user cannot claim or revoke a seat', function () {
    $card = ($this->create)();
    $first = ($this->invite)('recruiter', false);
    $user = User::factory()->create()->assignRole('employer');
    $this->actingAs($user)->post(route('employer.teams.accept', $first))->assertNotFound();
    $this->delete(route('employer.teams.remove', $first))->assertNotFound();
    $otherCompany = Employer::factory()->active()->for($this->owner)->create();
    $this->actingAs($this->owner)->post(route('employer.teams.invite', $otherCompany), ['email' => $user->email, 'role' => 'recruiter'])->assertSessionHasNoErrors();
    $second = HiringMember::where('user_id', $user->id)->sole();
    $this->actingAs($user)->post(route('employer.teams.accept', $second))->assertRedirect();
    $this->get($this->url)->assertNotFound();
    $this->actingAs($this->owner);
    foreach ([$user, $this->other] as $invalid) {
        $this->patchJson(route('employer.pipeline.assign', $card), ['revision' => 1, 'assigned_to' => $invalid->id])->assertNotFound();
    }
    $this->delete(route('employer.teams.remove', $first))->assertRedirect();
    $this->actingAs($this->other)->post(route('employer.teams.accept', $first))->assertNotFound();
    expect($card->fresh()->assigned_to)->toBeNull();
});
