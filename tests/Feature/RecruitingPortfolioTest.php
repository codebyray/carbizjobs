<?php

use App\Enums\LinkType;
use App\Models\ApplicationSubmission;
use App\Models\CandidateProfile;
use App\Models\Employer;
use App\Models\JobListing;
use App\Models\PipelineEntry;
use App\Models\PortfolioProject;
use App\Models\User;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function () {
    Storage::fake('local');
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->company = Employer::factory()->active()->for($this->owner)->create();
    $this->job = JobListing::factory()->published()->remote()->for($this->company)->create(['link_type' => LinkType::OnSite]);
    $this->person = User::factory()->create()->assignRole('candidate');
    $this->profile = CandidateProfile::forceCreate(['user_id' => $this->person->id, 'visibility' => 'employers',
        'display_name' => 'Hidden identity', 'handle' => 'hidden-handle', 'headline' => 'Fabricator', 'intro' => 'Metalwork', 'discoverable' => false]);
    $this->project = fn ($title, $visibility = 'employers') => PortfolioProject::forceCreate([
        'user_id' => $this->person->id, 'title' => $title, 'visibility' => $visibility, 'before_photo' => (string) Str::uuid(),
        'details' => ['description' => 'Built a jig', 'result' => 'Repeatable bends', 'skills' => ['Brazing'], 'tools' => ['Pipe bender'], 'completed' => null],
    ]);
    $this->sample = ($this->project)('Exhaust rebuild');
    $this->other = ($this->project)('Chassis rails', 'profile');
    $this->draft = ($this->project)('Private draft', 'private');
    Storage::disk('local')->put($this->sample->path($this->sample->before_photo), UploadedFile::fake()->image('test.jpg')->get());
    $this->apply = route('candidate.submissions.store', $this->job);
    $this->payload = ['experience' => 'Metal fabrication', 'published_at' => $this->job->published_at->timestamp,
        'consent' => 1, 'version' => $this->job->applicationVersion($this->person)];
    $this->actingAs($this->person);
    $this->submit = function (array $projects, bool $share = false) {
        $this->post($this->apply, $this->payload + ['projects' => $projects, 'share_with_recruiter' => $share])->assertRedirect()->assertSessionHasNoErrors();

        return ApplicationSubmission::sole();
    };
});

test('Quick Apply rejects private, foreign, duplicate, excessive and stale selections before sending', function () {
    $this->get(route('candidate.submissions.create', $this->job))->assertOk()->assertSee('Exhaust rebuild')->assertDontSee('Private draft');
    $foreign = ($this->project)('Foreign project');
    $foreign->forceFill(['user_id' => User::factory()->create()->id])->save();
    $key = $this->sample->selectionKey();
    foreach ([[$foreign->selectionKey()], [$this->draft->selectionKey()], [$key, $key], ['1-1', '2-1', '3-1', '4-1']] as $keys) {
        $this->post($this->apply, $this->payload + ['projects' => $keys])->assertSessionHasErrors();
    }
    $this->sample->increment('revision');
    $this->post($this->apply, $this->payload + ['projects' => [$key]])->assertSessionHasErrors('projects');
    $this->profile->forceFill(['visibility' => 'private'])->save();
    $this->post($this->apply, $this->payload + ['projects' => [$this->other->selectionKey()]])->assertSessionHasErrors('projects');
    expect(ApplicationSubmission::count())->toBe(0);
    $this->post($this->apply, $this->payload)->assertSessionHasNoErrors();
    expect(ApplicationSubmission::sole()->portfolioProjects)->toBeEmpty();
});

test('only selected work is linked and access is rechecked for records, comparisons and original photo URLs', function () {
    $entry = ($this->submit)([$this->sample->selectionKey()]);
    $record = route('employer.applicants.record', $entry);
    $photo = route('employer.applicants.portfolio.photo', [$entry, $this->sample, $this->sample->before_photo]);
    $unlink = route('candidate.submissions.portfolio.remove', [$entry, $this->sample]);
    $this->get(route('candidate.submissions.show', $entry))->assertOk()->assertSee('Linked projects')->assertSee($unlink);
    $this->actingAs(User::factory()->create()->assignRole('candidate'))->delete($unlink)->assertNotFound();
    $outsider = User::factory()->create()->assignRole('employer');
    Employer::factory()->active()->for($outsider)->create();
    $this->actingAs($outsider)->get($photo)->assertNotFound();
    $this->actingAs($this->owner)->get(route('employer.applicants.index'))->assertOk()->assertSee($record.'#portfolio');
    $this->get($record)->assertOk()->assertSee('Exhaust rebuild')->assertSee('Selected for this job')->assertSee($photo)
        ->assertDontSee('hidden-handle')->assertDontSee('Hidden identity')->assertDontSee('Chassis rails')->assertDontSee('Private draft');
    $this->get($photo)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
    $this->get(route('employer.applicants.portfolio.photo', [$entry, $this->other, $this->other->before_photo]))->assertNotFound();

    $second = $entry->replicate();
    $second->user_id = User::factory()->create()->assignRole('candidate')->id;
    $second->save();
    // Discovery alone must not attach work to a job application.
    $this->profile->forceFill(['discoverable' => true])->save();
    $compare = route('employer.applicants.compare');
    foreach ([$entry, $second] as $app) {
        $this->postJson($compare, ['add' => 'application-'.$app->id])->assertOk();
    }
    $this->get($compare)->assertOk()->assertSee('Exhaust rebuild')->assertSee('Pipe bender')->assertSee($record.'#portfolio')->assertDontSee('Chassis rails');
    $this->sample->forceFill(['title' => 'New exhaust'])->save();
    $this->get($record)->assertSee('New exhaust');
    $this->actingAs($this->person)->delete($unlink)->assertRedirect(route('candidate.submissions.show', $entry));
    $this->actingAs($this->owner)->get($photo)->assertNotFound();
    $this->get($compare)->assertOk()->assertDontSee('Pipe bender');
    $this->get($record)->assertDontSee('New exhaust');
    expect($this->sample->fresh()->visibility)->toBe('employers')->and($entry->fresh()->withdrawn_at)->toBeNull();
});

test('current assignment and independent profile audience both limit recruiter access', function () {
    $this->profile->forceFill(['visibility' => 'public'])->save();
    $entry = ($this->submit)([$this->sample->selectionKey(), $this->other->selectionKey()], true);
    $recruiter = User::factory()->create()->assignRole('employer');
    $this->company->hiringMembers()->forceCreate(['owner_id' => $this->owner->id, 'user_id' => $recruiter->id,
        'role' => 'recruiter', 'accepted_at' => now(), 'expires_at' => now()->addDay()]);
    $this->actingAs($this->owner)->post(route('employer.applicants.pipeline', $entry),
        ['stage' => 'interested', 'assigned_to' => $recruiter->id, 'revision' => 0])->assertSessionHasNoErrors();
    $card = PipelineEntry::sole();
    $record = route('employer.pipeline.record', $card);
    $this->get(route('employer.pipeline.index'))->assertOk()->assertSee($record.'#portfolio');
    $this->actingAs($recruiter)->get($record)->assertOk()->assertSee('Chassis rails')->assertDontSee('Exhaust rebuild');
    $photo = route('employer.applicants.portfolio.photo', [$entry, $this->sample, $this->sample->before_photo]);
    $this->get($photo)->assertNotFound();
    Employer::factory()->active()->for($recruiter)->create();
    $this->get($photo)->assertOk();
    $card->forceFill(['assigned_to' => null])->save();
    $this->get($photo)->assertNotFound();
});

test('privacy changes and withdrawal remove application links permanently', function (string $action) {
    $entry = ($this->submit)([$this->sample->selectionKey()]);
    (match ($action) {
        'project' => $this->patch(route('candidate.portfolio.visibility', $this->sample), ['visibility' => 'private', 'revision' => 1]),
        'profile' => $this->patch(route('candidate.profile.visibility'), ['visibility' => 'private', 'revision' => $this->profile->fresh()->revision]),
        'withdraw' => $this->patch(route('candidate.submissions.withdraw', $entry)),
    })->assertSessionHasNoErrors();
    expect($entry->portfolioProjects()->count())->toBe(0);
})->with(['project', 'profile', 'withdraw']);

test('shortlists and candidate search expose only portfolio items from an eligible profile', function () {
    $this->profile->forceFill(['discoverable' => true])->save();
    $this->actingAs($this->owner)->putJson(route('candidates.save', $this->profile->handle))->assertOk();
    $saved = $this->owner->savedCandidates()->sole();
    $url = route('employer.shortlists.record', $saved);
    $this->get(route('employer.shortlists.index'))->assertOk()->assertSee($url.'#portfolio')->assertSee('2 projects');
    $this->get($url)->assertOk()->assertSee('Chassis rails')->assertSee('Exhaust rebuild')->assertDontSee('Private draft');
    $this->get(route('employer.search.index', ['company' => $this->company->id]))->assertOk()->assertSee('2 projects');
});
