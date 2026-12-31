<?php

use App\Enums\ApplicationStatus;
use App\Enums\LinkType;
use App\Models\ApplicationSubmission;
use App\Models\Employer;
use App\Models\ExternalJob;
use App\Models\JobApplication;
use App\Models\JobListing;
use App\Models\JobOffer;
use App\Models\JobSource;
use App\Models\State;
use App\Models\User;
use App\Models\ZipCode;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->travelTo('2027-01-09 02:00:00');
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->company = Employer::factory()->active()->for($this->owner)->create(['name' => 'Confidential Auto']);
    $this->candidate = User::factory()->create()->assignRole('candidate');
    $this->actingAs($this->candidate);
    $this->job = JobListing::factory()->published()->for($this->company)->create([
        'title' => 'Body technician', 'workplace' => 'remote', 'city' => null, 'state_code' => null,
        'zip_code' => null, 'is_confidential' => true, 'link_type' => LinkType::OnSite,
    ]);
    $this->receipt = ApplicationSubmission::forceCreate([
        'job_listing_id' => $this->job->id, 'owner_id' => $this->owner->id, 'user_id' => $this->candidate->id,
        'job_title' => $this->job->title, 'company_name' => 'Confidential', 'applicant' => ['name' => 'Private resume'],
    ]);
    $this->board = route('candidate.applications.board');
    $this->add = route('candidate.applications.create-card');
    $this->details = route('candidate.applications.editor', ['submission', $this->receipt]);
    $this->fields = ['label' => 'Parts advisor', 'private_company' => 'Summit Autos', 'notes' => 'Ask about tools',
        'priority' => 'high', 'follow_up_on' => '2027-01-08', 'status' => 'applied'];
    $this->card = fn (string $stage) => $this->get($this->board)->assertOk()->viewData('lanes')->get($stage)->sole();
});

test('saved and submitted jobs merge without writes and private moves never change an application', function () {
    $this->get($this->board)->assertOk()->assertSee(route('candidate.submissions.show', $this->receipt))
        ->assertDontSee('Confidential Auto')->assertDontSee('Private resume')->assertViewHas('activeCount', 1);
    $this->assertDatabaseCount('job_applications', 0);
    $this->put(route('candidate.bookmark', ['direct', $this->job]));
    $card = ($this->card)('applied');
    expect($card['source'])->toBe('submission')->and($card['tracked'])->toBeTrue();
    $this->get($this->details)->assertOk()->assertSee($card['revision']);
    $this->patchJson($this->details, ['revision' => $card['revision'], 'status' => 'hired', 'notes' => 'Check start date'])
        ->assertOk()->assertJsonPath('message', 'Private tracker updated · Hired');
    $this->delete(route('candidate.bookmark', ['direct', $this->job]));
    $entry = JobApplication::sole();
    expect($entry->status)->toBe(ApplicationStatus::Hired)->and($entry->notes)->toBe('Check start date')
        ->and($entry->saved_job_id)->toBeNull()->and($entry->application_submission_id)->toBe($this->receipt->id)
        ->and($this->receipt->refresh()->status())->toBe('Submitted');
    $this->patchJson($this->details, ['revision' => $card['revision'], 'status' => 'saved'])->assertConflict();
    $this->get($this->board)->assertDontSee('Check start date')->assertSee('Application · Submitted');
    $this->get($this->details)->assertSee('Check start date');
    $this->assertDatabaseCount('notifications', 0);
});

test('untracked receipts reflect interview, offer and final decisions and remain organizable after listing deletion', function () {
    $this->receipt->forceFill(['invitation' => 'phone', 'invited_at' => now()])->save();
    expect(($this->card)('interviewing')['actual'])->toBe('Interview invitation');
    $offer = JobOffer::forceCreate([
        'application_submission_id' => $this->receipt->id, 'job_listing_id' => $this->job->id, 'owner_id' => $this->owner->id,
        'candidate_id' => $this->candidate->id, 'employer_id' => $this->company->id,
        'expires_at' => now()->addDay(), 'terms' => ['salary' => 'Confidential terms'],
    ]);
    expect(($this->card)('offer')['actual'])->toBe('Offer');
    $this->get($this->board)->assertDontSee('Confidential terms');
    $offer->forceFill(['status' => 'withdrawn'])->save();
    $this->receipt->forceFill(['rejected_at' => now()])->save();
    $this->get($this->board)->assertViewHas('activeCount', 0);
    $this->get($this->board.'?view=closed')->assertSee('Application · Not selected');
    $this->receipt->forceFill(['rejected_at' => null, 'hired_at' => now()])->save();
    $card = ($this->card)('hired');
    $this->patchJson($this->details, ['revision' => $card['revision'], 'status' => 'offer'])->assertOk();
    $this->job->forceDelete();
    expect(($this->card)('offer')['actual'])->toBe('Hired');
    $this->get($this->board)->assertViewHas('activeCount', 1);
});

test('outside applications use encrypted tracker data and existing follow-up reminders through moves', function () {
    $this->postJson($this->add, $this->fields + ['user_id' => $this->owner->id, 'job_listing_id' => $this->job->id])->assertOk();
    $entry = $this->candidate->applications()->sole();
    expect($entry->job_listing_id)->toBeNull()->and($entry->getRawOriginal('private_company'))->not->toContain('Summit Autos')
        ->and($entry->getRawOriginal('notes'))->not->toContain('Ask about tools')
        ->and($entry->applied_on->toDateString())->toBe('2027-01-08');
    $this->get(route('candidate.actions.index'))->assertSee('Parts advisor')->assertSee('Summit Autos')->assertSee('Due today');
    $card = $this->get($this->board.'?priority=high&source=tracker&due=1&q=summit')->assertOk()
        ->assertDontSee('Body technician')->assertSee('Due today')->viewData('lanes')->get('applied')->sole();
    $url = route('candidate.applications.editor', ['tracker', $entry]);
    $this->patchJson($url.'?priority=low&notes=replace', ['revision' => $card['revision'], 'status' => 'offer'])->assertOk();
    expect($entry->refresh()->notes)->toBe('Ask about tools')->and($entry->priority)->toBe('high')
        ->and($entry->follow_up_on->toDateString())->toBe('2027-01-08');
    $this->patchJson($url, ['revision' => ($this->card)('offer')['revision'], 'status' => 'archived'])->assertOk();
    expect($entry->refresh()->follow_up_on)->toBeNull();
    $this->get(route('candidate.actions.index'))->assertDontSee('Parts advisor');
    $this->get($this->board.'?view=closed')->assertSee('Parts advisor');
    $this->get(route('candidate.applications.index').'?status=archived')->assertSee('Summit Autos');
});

test('partner jobs follow visibility rules and high priority sorts first', function () {
    State::insert(['code' => 'CA', 'name' => 'California']);
    ZipCode::insert(['code' => '92555', 'state_code' => 'CA', 'city' => 'Moreno Valley', 'aliases' => '[]']);
    $source = JobSource::factory()->create(['is_enabled' => true]);
    $partner = ExternalJob::factory()->for($source, 'source')->create(['title' => 'Partner mechanic']);
    $this->candidate->applications()->create(['external_job_id' => $partner->id, 'status' => 'applied', 'priority' => 'high']);
    $this->get($this->board)->assertSeeInOrder(['Partner mechanic', 'Body technician']);
    $source->forceFill(['is_enabled' => false])->save();
    $this->get($this->board)->assertDontSee('Partner mechanic')->assertSee('Listing unavailable');
});

test('workspace edits check ownership, validation, role and create permission', function () {
    $this->postJson($this->add, ['priority' => 'urgent', 'status' => 'bad', 'follow_up_on' => '2026-01-01'])
        ->assertJsonValidationErrors(['priority', 'status', 'label', 'private_company', 'follow_up_on']);
    $this->postJson($this->add, $this->fields)->assertOk();
    $other = User::factory()->create()->assignRole('candidate');
    $url = route('candidate.applications.editor', ['tracker', JobApplication::sole()]);
    $this->actingAs($other)->get($this->board)->assertDontSee('Parts advisor')->assertDontSee('Body technician');
    foreach ([$url, $this->details] as $target) {
        $this->get($target)->assertNotFound();
        $this->patchJson($target, ['status' => 'hired'])->assertNotFound();
    }
    $this->actingAs($this->owner)->get($this->board)->assertForbidden();
    $this->postJson($this->add, $this->fields)->assertForbidden();
    $this->candidate->roles()->first()->revokePermissionTo('applications.own.create');
    $this->actingAs($this->candidate->fresh())->get($this->details)->assertForbidden();
    $this->postJson($this->add, $this->fields)->assertForbidden();
    $this->candidate->roles()->first()->revokePermissionTo('applications.own.update');
    $this->actingAs($this->candidate->fresh())->get($url)->assertForbidden();
    $this->get($this->board)->assertOk()->assertDontSee('draggable="true"', false);
});
