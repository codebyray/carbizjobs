<?php

use App\Enums\LinkType;
use App\Models\ApplicationSubmission;
use App\Models\Employer;
use App\Models\Interview;
use App\Models\JobListing;
use App\Models\User;
use App\Services\InterviewHistory;
use Carbon\CarbonImmutable;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-03-15 14:00 UTC'));
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    $this->candidate = User::factory()->create()->assignRole('candidate');
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->company = Employer::factory()->active()->for($this->owner)->create();
    $this->listing = fn (array $data = []) => JobListing::factory()->published()->remote()->for($this->company)
        ->create($data + ['link_type' => LinkType::OnSite]);
    $this->receipt = fn (array $data = []) => ApplicationSubmission::forceCreate($data + [
        'user_id' => $this->candidate->id, 'owner_id' => $this->owner->id, 'job_listing_id' => ($this->listing)()->id,
        'job_title' => 'Technician', 'company_name' => 'Hidden company', 'applicant' => ['experience' => 'Hidden text'],
        'created_at' => now()->subDays(2),
    ]);
    $this->url = route('candidate.applications.readiness');
});

test('a private report enforces ownership, abilities and period choices', function () {
    $other = User::factory()->create()->assignRole('candidate');
    ($this->receipt)(['user_id' => $other->id]);
    $this->get($this->url)->assertRedirect(route('login'));
    $this->actingAs($this->owner)->get($this->url)->assertForbidden();
    $this->actingAs($this->candidate)->get($this->url.'?user_id='.$other->id)
        ->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertSee('No Quick Apply submissions')
        ->assertSee('Prepare a resume')->assertViewHas('days', 30);
    $this->getJson($this->url.'?days=365')->assertJsonValidationErrors('days');
    $this->candidate->roles()->first()->revokePermissionTo('profile.own.view');
    $this->actingAs($this->candidate->fresh())->get($this->url)->assertForbidden();
});

test('submitted versions survive rename, replacement and removal without sharing private labels', function () {
    Storage::fake('local');
    $this->actingAs($this->candidate);
    $draft = $this->candidate->resumeDrafts()->forceCreate(['label' => 'Private draft', 'revision' => (string) Str::uuid(), 'content' => []]);
    $file = $this->candidate->resumes()->forceCreate([
        'path' => 'private/file1', 'label' => 'Private first', 'filename' => 'same.pdf', 'size' => 12,
        'format' => 'pdf', 'uploaded_at' => now(), 'is_default' => true, 'resume_draft_id' => $draft->id,
        'draft_revision' => (string) Str::uuid(),
    ]);
    $send = function (array $extra = []) use ($file) {
        $job = ($this->listing)(['required_specialties' => ['Diesel diagnostics']]);
        Storage::disk('local')->put($file->path, 'Selected PDF');
        $this->post(route('candidate.submissions.store', $job), $extra + [
            'version' => $job->applicationVersion($this->candidate), 'published_at' => $job->published_at->timestamp,
            'resume' => $file->selectionKey(), 'consent' => '1', 'private_materials' => ['letter' => true],
        ])->assertSessionHasNoErrors();

        return $this->candidate->submissions()->where('job_listing_id', $job->id)->sole();
    };
    $this->get($this->url)->assertSee('Review saved PDFs');
    $entry = $send(['cover_letter' => 'Hidden introduction', 'qualifications' => [['answer' => 'no', 'note' => 'Hidden evidence']]]);
    $entry->forceFill(['rejected_at' => now()])->save();
    expect($entry->getRawOriginal('private_materials'))->not->toContain('Private first', $file->selectionKey())
        ->and($entry->toArray())->not->toHaveKey('private_materials')
        ->and(json_encode($entry->applicant))->not->toContain('Private first', $file->selectionKey());
    $file->forceFill(['label' => 'Private rename'])->save();
    $second = $send();
    $file->forceFill(['path' => 'private/file2', 'label' => 'Private replacement'])->save();
    $send();
    $file->delete();
    $page = $this->get($this->url)->assertOk()->assertSee('Private rename')->assertSee('Private replacement')
        ->assertSee('Diesel diagnostics')->assertDontSee('Hidden introduction')->assertDontSee('Hidden evidence');
    expect($page->viewData('versions'))->toHaveCount(2)
        ->and($page->viewData('versions')[1])->toMatchArray(['sent' => 2, 'letters' => 1, 'responses' => 1, 'latest' => $second->id])
        ->and($page->viewData('letters')['without']['sent'])->toBe(2)
        ->and($page->viewData('letters')['with']['responses'])->toBe(1);
    $this->actingAs($this->owner)->get(route('employer.applicants.index'))->assertOk()
        ->assertDontSee('Private first')->assertDontSee('Private rename')->assertDontSee('Private replacement');
});

test('only shared outcomes count once per receipt through withdrawal and the Eastern reporting cutoff', function () {
    $entry = ($this->receipt)(['invited_at' => now()->subDay(), 'invitation' => 'video',
        'applicant' => ['resume' => ['filename' => 'Hidden.pdf'], 'cover_letter' => 'Hidden letter']]);
    $entry->communications()->forceCreate(['kind' => 'question', 'body' => 'Hidden question']);
    $meeting = Interview::forceCreate([
        'job_listing_id' => $entry->job_listing_id, 'application_submission_id' => $entry->id,
        'starts_at' => now()->addDay(), 'active_until' => now()->addDay()->addHour(),
        'timezone' => 'America/Denver', 'status' => 'confirmed', 'format' => 'video',
        'duration' => 60, 'slots' => [], 'location' => 'Hidden link',
    ]);
    InterviewHistory::record($meeting, 'confirm');
    $meeting->increment('revision');
    InterviewHistory::record($meeting, 'confirm');
    ($this->receipt)(['reviewed_at' => now(), 'created_at' => '2027-03-09 05:00:00']);
    ($this->receipt)(['withdrawn_at' => now()->subDay(), 'invited_at' => now()]);
    ($this->receipt)(['withdrawn_at' => now(), 'rejected_at' => now()->subHour()]);
    ($this->receipt)(['created_at' => '2027-03-09 04:59:59']);
    ($this->receipt)(['created_at' => now()->addMinute()]);
    $this->candidate->applications()->create(['applied_on' => now()->toDateString(), 'status' => 'offer', 'label' => 'Hidden tracker']);
    $page = $this->actingAs($this->candidate)->get($this->url.'?days=7')->assertOk()
        ->assertSee('Earlier attachments')->assertSee('Experience summary only')->assertSee('Practice for interviews')
        ->assertSee('66.7%')->assertSee('25%')->assertDontSee('Hidden');
    expect($page->viewData('counts'))->toMatchArray(['sent' => 4, 'eligible' => 3, 'responses' => 2, 'letters' => 1, 'invites' => 1, 'bookings' => 1])
        ->and($page->viewData('letters')['with']['bookings'])->toBe(1)
        ->and($this->get($this->url.'?days=90')->viewData('counts')['sent'])->toBe(5);
});
