<?php

use App\Enums\EmployerStatus;
use App\Enums\NoticeTopic;
use App\Models\CandidateProfile;
use App\Models\ContactRequest;
use App\Models\Employer;
use App\Models\MessageReport;
use App\Models\SkillEndorsement;
use App\Models\User;
use App\Notifications\PortalNotice;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->company = Employer::factory()->active()->for($this->owner)->create(['name' => 'Test Motors']);
    $this->candidate = User::factory()->create()->assignRole('candidate');
    $this->profile = CandidateProfile::forceCreate([
        'user_id' => $this->candidate->id, 'handle' => 'alex-park', 'display_name' => 'Alex Park', 'headline' => 'Technician',
        'intro' => 'Automotive projects', 'skills' => 'Diagnostics, Wheel alignment, DIAGNOSTICS', 'specialties' => 'Diesel', 'visibility' => 'public',
        'career_stage' => 'student', 'practical_skills' => 'Tire repair',
    ]);
    $this->thread = ContactRequest::forceCreate(['candidate_profile_id' => $this->profile->id, 'sender_id' => $this->owner->id,
        'employer_id' => $this->company->id, 'status' => 'accepted', 'introduction' => 'Interested in your experience.']);
    $this->library = route('candidate.endorsements.index');
    $this->inbox = route('employer.endorsements.index');
    $this->payload = ['contact' => $this->thread->id, 'skill' => 'Diagnostics'];
    $this->ask = function () {
        $this->actingAs($this->candidate)->post($this->library, $this->payload)->assertSessionHasNoErrors()->assertRedirect($this->library);

        return SkillEndorsement::sole();
    };
    $this->approve = ['action' => 'endorse', 'confirm' => 1, 'basis' => 'training'];
    $this->endorse = function () {
        $row = ($this->ask)();
        $this->actingAs($this->owner)->patch($this->inbox.'/'.$row->id, $this->approve)->assertSessionHasNoErrors()->assertRedirect($this->inbox);

        return $row->refresh();
    };
    $this->share = function ($row, $visibility) {
        $this->actingAs($this->candidate)->patch($this->library.'/'.$row->id, ['action' => 'share', 'previous' => $row->visibility, 'visibility' => $visibility])->assertSessionHasNoErrors();
        $row->refresh();
    };
});

test('connected companies can attest to observed skills but only the candidate chooses an audience', function () {
    $this->actingAs($this->candidate)->get($this->library)->assertOk()->assertSee('Test Motors')->assertSee('Tire repair')->assertSee('Diesel');
    $row = ($this->ask)();
    $this->actingAs($this->owner)->get($this->inbox)->assertOk()->assertSee('Diagnostics')->assertSee('Alex Park')->assertDontSee($this->candidate->email);
    $notice = $this->owner->inbox()->sole();
    expect($notice->mail_status)->toBeNull()->and(json_encode($notice->data))->not->toContain('Diagnostics');
    $alert = new PortalNotice(NoticeTopic::Endorsements, $notice->data);
    expect($alert->isActionable($this->owner, true))->toBeTrue()->and($alert->isActionable($this->candidate, true))->toBeFalse();
    $this->patch($this->inbox.'/'.$row->id, ['action' => 'endorse'])->assertSessionHasErrors(['basis', 'confirm']);
    $this->patch($this->inbox.'/'.$row->id, $this->approve + ['visibility' => 'profile'])->assertSessionHasNoErrors();
    expect($row->refresh()->visibility)->toBe('private')->and($alert->isActionable($this->owner, true))->toBeFalse();
    $this->patch($this->inbox.'/'.$row->id, $this->approve)->assertSessionHasErrors('action');
    $this->get($this->profile->url())->assertDontSee('Provided hands-on training');
    $this->actingAs($this->candidate)->get($this->library)->assertOk()->assertSee('Provided hands-on training');
    $reply = new PortalNotice(NoticeTopic::Endorsements, $this->candidate->inbox()->sole()->data);
    expect($reply->isActionable($this->candidate))->toBeTrue();
    ($this->share)($row, 'employers');
    $this->get(route('candidate.profile.preview'))->assertSee('Provided hands-on training');
    auth()->logout();
    $this->get($this->profile->url())->assertDontSee('Test Motors');
    $this->actingAs($this->owner)->get($this->profile->url())->assertSee('Provided hands-on training');
    ($this->share)($row, 'profile');
    auth()->logout();
    $this->get($this->profile->url())->assertSee('Test Motors')->assertSee('Provided hands-on training')->assertDontSee($this->owner->email);
    ($this->share)($row, 'private');
    auth()->logout();
    $this->get($this->profile->url())->assertDontSee('Test Motors');
});

test('a private profile withholds details but the original reviewer can still withdraw', function () {
    $row = ($this->endorse)();
    ($this->share)($row, 'profile');
    $this->profile->forceFill(['visibility' => 'private'])->save();
    $this->actingAs($this->owner)->get($this->inbox)->assertOk()->assertDontSee('Alex Park')->assertDontSee('Diagnostics')->assertSee('Withdraw endorsement');
    $this->patch($this->inbox.'/'.$row->id, ['action' => 'withdraw'])->assertSessionHasNoErrors();
    expect($row->refresh()->status)->toBe('withdrawn')->and($row->visibility)->toBe('private');
    $this->profile->forceFill(['visibility' => 'public'])->save();
    $this->actingAs($this->candidate)->patch($this->library.'/'.$row->id, ['action' => 'share', 'previous' => 'private', 'visibility' => 'profile'])->assertSessionHasErrors('action');
    $this->get($this->profile->url())->assertDontSee('Provided hands-on training');
});

test('pending or unrelated contacts, invented skills, duplicate requests and cross-account edits are rejected', function () {
    $this->actingAs(User::factory()->create()->assignRole('candidate'))->post($this->library, $this->payload)->assertNotFound();
    $this->actingAs($this->candidate)->post($this->library, ['skill' => 'Made up'] + $this->payload)->assertSessionHasErrors('skill');
    $this->thread->forceFill(['status' => 'pending'])->save();
    $this->post($this->library, $this->payload)->assertNotFound();
    $this->thread->forceFill(['status' => 'accepted'])->save();
    $row = ($this->ask)();
    $this->post($this->library, ['skill' => 'DIAGNOSTICS'] + $this->payload)->assertSessionHasErrors('skill');
    $other = User::factory()->create()->assignRole('employer');
    Employer::factory()->active()->for($other)->create();
    $this->actingAs($other)->get($this->inbox)->assertDontSee('Alex Park');
    $this->patch($this->inbox.'/'.$row->id, $this->approve)->assertNotFound();
    $this->actingAs($this->candidate)->patch($this->inbox.'/'.$row->id, $this->approve)->assertForbidden();
    $this->actingAs(User::factory()->create()->assignRole('candidate'))->patch($this->library.'/'.$row->id, ['action' => 'cancel'])->assertNotFound();
    expect($row->refresh()->status)->toBe('pending');
    $this->actingAs($this->candidate)->patch($this->library.'/'.$row->id, ['action' => 'cancel'])->assertSessionHasNoErrors();
    $this->actingAs($this->owner)->patch($this->inbox.'/'.$row->id, $this->approve)->assertSessionHasErrors('action');
});

test('declines have a cooldown and each employer account receives at most three requests per week', function () {
    $row = ($this->ask)();
    $this->actingAs($this->owner)->patch($this->inbox.'/'.$row->id, ['action' => 'decline'])->assertSessionHasNoErrors();
    expect($row->refresh()->status)->toBe('declined');
    $this->actingAs($this->candidate)->post($this->library, $this->payload)->assertSessionHasErrors('skill');
    foreach (['Wheel alignment', 'Diesel'] as $skill) {
        $this->post($this->library, ['skill' => $skill] + $this->payload)->assertSessionHasNoErrors();
    }
    $this->post($this->library, ['skill' => 'Tire repair'] + $this->payload)->assertSessionHasErrors('contact');
    $this->travel(31)->days();
    $this->post($this->library, $this->payload)->assertSessionHasNoErrors();
    expect(SkillEndorsement::count())->toBe(4);
});

test('closing a conversation, losing approval or a messaging pause removes the endorsement from display', function () {
    $row = ($this->endorse)();
    ($this->share)($row, 'profile');
    $this->company->forceFill(['status' => EmployerStatus::Pending])->save();
    $this->get($this->profile->url())->assertDontSee('Provided hands-on training');
    $this->company->forceFill(['status' => EmployerStatus::Active])->save();
    $this->get($this->profile->url())->assertSee('Provided hands-on training');
    $pause = MessageReport::forceCreate(['sender_id' => $this->owner->id, 'sent_at' => now(), 'evidence' => 'test', 'reason' => 'spam', 'restricted_until' => now()->addDay()]);
    $this->get($this->profile->url())->assertDontSee('Provided hands-on training');
    $this->post($this->library, ['skill' => 'Diesel'] + $this->payload)->assertNotFound();
    $pause->delete();
    $this->patch(route('candidate.contacts.respond', $this->thread), ['action' => 'block'])->assertSessionHasNoErrors();
    expect($row->refresh()->status)->toBe('closed')->and($row->visibility)->toBe('private');
    $this->get($this->profile->url())->assertDontSee('Provided hands-on training');
    $this->actingAs($this->owner)->get($this->inbox)->assertDontSee('Alex Park');
});

test('ending a connection closes its requests and prevents stale notifications', function () {
    $row = ($this->ask)();
    $notice = new PortalNotice(NoticeTopic::Endorsements, $this->owner->inbox()->sole()->data);
    $this->actingAs($this->owner)->get($this->inbox.'?endorsement='.$row->id)->assertSee('Alex Park');
    $this->patch(route('messages.update', $this->thread), ['action' => 'end'])->assertRedirect(route('messages.index'));
    expect($row->refresh()->status)->toBe('closed')->and($notice->isActionable($this->owner, true))->toBeFalse();
    $this->get($this->inbox.'?endorsement='.$row->id)->assertDontSee('Alex Park');
    $this->patch($this->inbox.'/'.$row->id, $this->approve)->assertNotFound();
});

test('editing a skill retires its endorsement instead of transferring it to a different claim', function () {
    $row = ($this->endorse)();
    ($this->share)($row, 'profile');
    $profile = $this->profile->only('display_name', 'headline', 'intro');
    $this->put(route('candidate.profile.save'), $profile + ['skills' => 'Painting', 'revision' => 1])->assertRedirect(route('candidate.profile.edit'))->assertSessionHasNoErrors();
    expect($row->refresh()->status)->toBe('removed');
    $this->put(route('candidate.profile.save'), $profile + ['skills' => 'Diagnostics', 'revision' => 2])->assertRedirect(route('candidate.profile.edit'))->assertSessionHasNoErrors();
    $this->get($this->profile->url())->assertDontSee('Provided hands-on training');
    $this->candidate->delete();
    expect(SkillEndorsement::count())->toBe(0);
});
