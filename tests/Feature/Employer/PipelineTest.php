<?php

use App\Enums\HiringStage;
use App\Models\CandidateProfile;
use App\Models\ContactRequest;
use App\Models\Employer;
use App\Models\JobListing;
use App\Models\PipelineEntry;
use App\Models\User;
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
});

test('verified employers start from saved candidates and see both board and list without leaking notes', function () {
    $this->get($this->index)->assertRedirect(route('login'));
    $this->actingAs($this->candidate)->get($this->index)->assertForbidden();
    $this->postJson($this->index, $this->data)->assertForbidden();
    $this->actingAs(User::factory()->unverified()->create()->assignRole('employer'))->postJson($this->index, $this->data)->assertForbidden();
    $this->actingAs($this->owner)->get($this->index)->assertOk()->assertSee('No candidates in your pipeline yet');
    $link = route('employer.pipeline.index', ['candidate' => $this->profile->id]);
    $this->get(route('employer.shortlists.index'))->assertOk()->assertSee($link);
    $this->get($link)->assertOk()->assertSee('data-open-on-load')->assertSee('Sam Hill');
    $card = ($this->create)();
    $this->get($this->index)->assertOk()->assertSee('pipeline-board')->assertSee('Sam Hill')->assertSee('Summit Motors')
        ->assertSee('1 note')->assertDontSee('Level two diagnostics')->assertHeader('Referrer-Policy', 'no-referrer');
    $this->get($this->index.'?view=list')->assertOk()->assertSee('pipeline-list')->assertSee($this->url);
    $this->get($this->url)->assertOk()->assertSee('Level two diagnostics')->assertSee('Added to Shortlisted')->assertSee($this->profile->url());
    expect($card->stage)->toBe(HiringStage::Shortlisted)->and($card->activities()->count())->toBe(2);
    expect(DB::table('pipeline_activities')->whereNotNull('note')->value('note'))->not->toContain('diagnostics');
    $this->postJson($this->index, $this->data)->assertJsonValidationErrors('candidate_profile_id');
    $this->assertDatabaseCount('pipeline_entries', 1);
    $this->assertDatabaseCount('job_applications', 0);
    expect($this->candidate->notifications()->count())->toBe(0);
});

test('stage transitions and notes are chronological, private, escaped and protected against stale edits', function () {
    $card = ($this->create)();
    $this->patchJson($this->url, ['revision' => 1, 'stage' => 'fake'])->assertJsonValidationErrors('stage');
    $this->patchJson($this->url, ['revision' => 1, 'stage' => 'hired', 'note' => 'Two actions'])->assertJsonValidationErrors('stage');
    $this->patchJson($this->url, ['revision' => 1, 'note' => str_repeat('A', 3001)])->assertJsonValidationErrors('note');
    $this->patchJson($this->url, ['revision' => 1, 'stage' => 'shortlisted'])->assertOk();
    foreach (array_slice(HiringStage::cases(), 1) as $index => $stage) {
        $this->patchJson($this->url, ['revision' => $index + 1, 'stage' => $stage->value])->assertOk();
        expect($card->refresh()->stage)->toBe($stage);
    }
    $this->patchJson($this->url, ['revision' => 7, 'note' => '<b>Job-related observation</b>'])->assertOk();
    $this->get($this->url)->assertSeeInOrder(['&lt;b&gt;Job-related observation&lt;/b&gt;', 'Hired → Rejected', 'Offer extended → Hired', 'Interviewing → Offer extended', 'Level two diagnostics'], false);
    $this->patchJson($this->url, ['revision' => 1, 'stage' => 'interested'])->assertJsonValidationErrors('revision');
    $this->deleteJson($this->url, ['revision' => 1])->assertJsonValidationErrors('revision');
    expect($card->activities()->count())->toBe(9)->and($card->refresh()->revision)->toBe(8);
    $this->deleteJson($this->url, ['revision' => 8])->assertOk();
    $this->assertDatabaseCount('pipeline_activities', 0);
    $this->assertDatabaseCount('pipeline_entries', 0);
    $this->assertDatabaseCount('saved_candidates', 1);
    expect($this->candidate->notifications()->count())->toBe(0);
});

test('positions are independent and company, listing, stage and candidate filters agree', function () {
    $card = ($this->create)();
    $company = Employer::factory()->active()->for($this->owner)->create(['name' => 'Second Motors']);
    $second = JobListing::factory()->published()->for($company)->create(['title' => 'Shop lead'] + $this->remote);
    $this->postJson($this->index, ['job_listing_id' => $second->id, 'note' => 'Second position', 'stage' => 'interested'] + $this->data)->assertCreated();
    $other = PipelineEntry::whereKeyNot($card->id)->sole();
    $otherUrl = route('employer.pipeline.show', $other);
    $this->get($otherUrl)->assertSee('Second position')->assertDontSee('Level two diagnostics');
    foreach ([['company' => $company->id], ['listing' => $second->id], ['stage' => 'interested']] as $filter) {
        $this->get(route('employer.pipeline.index', $filter))->assertOk()->assertSee($otherUrl)->assertDontSee($this->url);
    }
    $this->get($this->index.'?q=Diesel&view=list')->assertSee($otherUrl)->assertSee($this->url);
    $this->get($this->index.'?q=diagnostics')->assertSee('No matches in this view');
    $this->get($this->index.'?q=missing')->assertDontSee($otherUrl);
    $this->get($this->index.'?company='.$this->company->id.'&listing='.$second->id)->assertNotFound();
    $this->getJson($this->index.'?stage=interested')->assertOk()->assertJsonStructure(['html']);
    $this->saved->delete();
    $this->get($this->url)->assertOk();
    $this->deleteJson($this->url, ['revision' => 1])->assertOk();
    $this->get($otherUrl)->assertSee('Second position');
});

test('someone else cannot access the pipeline and revoking visibility or approval conceals even counts and history', function () {
    $card = ($this->create)();
    $this->actingAs($this->other)->get($this->index)->assertOk()->assertDontSee('Sam Hill')->assertDontSee('Summit Motors');
    $this->get($this->index.'?listing='.$this->job->id)->assertNotFound();
    $this->postJson($this->index, $this->data)->assertNotFound();
    $this->get($this->url)->assertNotFound();
    $this->patchJson($this->url, ['revision' => 1, 'note' => 'Other account'])->assertNotFound();
    $this->deleteJson($this->url, ['revision' => 1])->assertNotFound();
    $this->actingAs($this->candidate)->get($this->url)->assertForbidden();
    $this->actingAs($this->owner);
    foreach ([[$this->profile, 'visibility', 'private'], [$this->candidate, 'status', 'suspended'], [$this->company, 'status', 'suspended'], [$this->company, 'user_id', $this->other->id]] as [$model,$key,$value]) {
        $old = $model->$key;
        $model->forceFill([$key => $value])->save();
        $this->get($this->index)->assertOk()->assertSee('0 entries')->assertDontSee('Sam Hill');
        $this->get($this->url)->assertNotFound();
        $this->patchJson($this->url, ['revision' => 1, 'stage' => 'hired'])->assertNotFound();
        $this->deleteJson($this->url, ['revision' => 1])->assertNotFound();
        $model->forceFill([$key => $old])->save();
    }
    expect($card->refresh()->revision)->toBe(1);
    $this->get($this->url)->assertOk();
    $this->profile->delete();
    $this->assertDatabaseCount('pipeline_entries', 0);
    $this->assertDatabaseCount('pipeline_activities', 0);
});

test('only current live positions and known visible candidates can be added, existing hiring continues after expiry', function () {
    $this->actingAs($this->owner);
    $draft = JobListing::factory()->for($this->company)->create($this->remote);
    $other = JobListing::factory()->published()->create($this->remote);
    foreach ([$draft, $other] as $job) {
        $this->postJson($this->index, ['job_listing_id' => $job->id] + $this->data)->assertNotFound();
    }
    $this->profile->forceFill(['visibility' => 'private'])->save();
    $this->postJson($this->index, $this->data)->assertNotFound();
    $this->profile->forceFill(['visibility' => 'public'])->save();
    $this->saved->delete();
    $this->postJson($this->index, $this->data)->assertNotFound();
    $request = ContactRequest::forceCreate(['candidate_profile_id' => $this->profile->id, 'employer_id' => $this->company->id, 'sender_id' => $this->owner->id, 'status' => 'accepted', 'responded_at' => now(), 'introduction' => 'Intro']);
    $card = ($this->create)();
    $this->get($this->url)->assertSee(route('messages.show', $request));
    $request->forceFill(['status' => 'blocked'])->save();
    $this->get($this->url)->assertDontSee(route('messages.show', $request));
    $this->travel(35)->days();
    $this->postJson($this->index, $this->data)->assertNotFound();
    $this->get($this->index)->assertOk()->assertSee('Expired');
    $this->patchJson($this->url, ['stage' => 'hired', 'revision' => 1])->assertOk();
    $this->job->delete();
    $this->get($this->url)->assertNotFound();
});

test('read-only employers cannot move, annotate, add or remove entries', function () {
    ($this->create)();
    $this->owner->roles()->first()->revokePermissionTo('applications.own.update');
    $this->actingAs($this->owner->fresh())->get($this->index)->assertOk()->assertDontSee('data-stage-select')->assertDontSee('id="pipeline-add"', false);
    $this->get($this->url)->assertOk()->assertDontSee('data-note');
    $this->postJson($this->index, $this->data)->assertForbidden();
    $this->patchJson($this->url, ['stage' => 'hired', 'revision' => 1])->assertForbidden();
    $this->deleteJson($this->url, ['revision' => 1])->assertForbidden();
});

test('busy stages have independent limits, paginated lists and paginated activity', function () {
    $first = ($this->create)();
    for ($i = 1; $i <= 20; $i++) {
        $job = JobListing::factory()->published()->for($this->company)->create($this->remote);
        $this->postJson($this->index, ['job_listing_id' => $job->id] + $this->data)->assertCreated();
    }
    $this->patchJson($this->url, ['revision' => 1, 'stage' => 'interviewing'])->assertOk();
    $this->get($this->index)->assertOk()->assertSee('View all 20')->assertSee($this->url)
        ->assertViewHas('entries', fn ($entries) => $entries->count() === 11);
    $this->get($this->index.'?view=list&page=2')->assertOk()
        ->assertViewHas('entries', fn ($entries) => $entries->count() === 1 && $entries->total() === 21);
    $this->get($this->index.'?stage=shortlisted')->assertOk()->assertDontSee('draggable="true"', false);
    foreach (range(1, 15) as $number) {
        $first->record(note: 'Observation '.$number);
    }
    $this->get($this->url)->assertOk()->assertSee('Observation 15')->assertSee('Older')->assertDontSee('Level two diagnostics');
    $this->get($this->url.'?page=2')->assertOk()->assertSee('Newer')->assertSee('Level two diagnostics')->assertDontSee('Observation 15');
});
