<?php

use App\Enums\EmployerStatus;
use App\Enums\LinkType;
use App\Models\CandidateProfile;
use App\Models\Employer;
use App\Models\JobListing;
use App\Models\PipelineEntry;
use App\Models\User;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->company = Employer::factory()->active()->for($this->owner)->create(['name' => 'Summit Motor Group']);
    $this->job = JobListing::factory()->published()->for($this->company)->create([
        'title' => 'Service advisor', 'workplace' => 'remote', 'city' => null, 'state_code' => null,
        'zip_code' => null, 'link_type' => LinkType::OnSite,
    ]);
    $this->candidate = User::factory()->create(['name' => 'Casey Candidate'])->assignRole('candidate');
    $this->recruiter = User::factory()->create(['name' => 'Robin Recruiter'])->assignRole('employer');
    $this->seat = $this->company->hiringMembers()->forceCreate(['owner_id' => $this->owner->id, 'user_id' => $this->recruiter->id,
        'role' => 'recruiter', 'accepted_at' => now(), 'expires_at' => now()->addDay()]);
    $this->index = route('employer.applicants.index');
    $this->send = function (bool $share = false, bool $attach = true) {
        $this->actingAs($this->candidate);
        $data = ['version' => $this->job->applicationVersion($this->candidate), 'experience' => 'Diesel experience',
            'published_at' => $this->job->published_at->timestamp, 'consent' => 1];
        if ($share) {
            $data['share_with_recruiter'] = 1;
        }
        if ($attach) {
            $this->post(route('candidate.resumes.store'), ['label' => 'Private document',
                'file' => UploadedFile::fake()->createWithContent('Advisor.pdf', "%PDF-1.4\nPrivate CV\n%%EOF")])->assertSessionHasNoErrors();
            $data['resume'] = $this->candidate->resumes()->latest('id')->first()->selectionKey();
        }
        $this->post(route('candidate.submissions.store', $this->job), $data)->assertSessionHasNoErrors();
        $entry = $this->candidate->submissions()->latest('id')->firstOrFail();
        $this->document = route('employer.applicants.resume', $entry);
        $this->link = route('employer.applicants.pipeline', $entry);
        $this->actingAs($this->owner);

        return $entry;
    };
    $this->params = ['stage' => 'interested', 'assigned_to' => $this->recruiter->id, 'revision' => 0];
});

test('owners can search encrypted snapshots, filter and sort submissions across their listings only', function () {
    $this->get($this->index)->assertRedirect(route('login'));
    $this->actingAs($this->candidate)->get($this->index)->assertForbidden();
    $first = ($this->send)();
    $job = $this->job;
    $this->patch(route('employer.applicants.review', $first), ['inbox' => 1])->assertSessionHas('notice');
    $this->job = JobListing::factory()->published()->for($this->company)->create(['title' => 'Parts manager', 'workplace' => 'remote', 'city' => null, 'state_code' => null, 'zip_code' => null, 'link_type' => LinkType::OnSite]);
    $this->candidate = User::factory()->create(['name' => 'Jordan Applicant'])->assignRole('candidate');
    ($this->send)(false, false);
    $this->get($this->index)->assertOk()->assertSeeInOrder(['Jordan Applicant', 'Casey Candidate'])->assertSee('Add to pipeline');
    $this->get($this->index.'?sort=oldest')->assertSeeInOrder(['Casey Candidate', 'Jordan Applicant']);
    foreach (['q=caSEy', 'listing='.$job->id, 'status=reviewed', 'resume=attached'] as $filter) {
        $this->get($this->index.'?'.$filter)->assertOk()->assertSee('Casey Candidate')->assertDontSee('Jordan Applicant');
    }
    $this->get($this->index.'?q='.urlencode($this->candidate->email))->assertSee('Jordan Applicant')->assertDontSee('Casey Candidate');
    $this->get($this->index.'?status=new&resume=none')->assertSee('Jordan Applicant')->assertDontSee('Casey Candidate');
    $this->get($this->index.'?q=%25')->assertSee('No matching applications');
    $this->actingAs($this->recruiter)->get($this->index)->assertDontSee('Casey Candidate')->assertDontSee('Service advisor');
    $this->get($this->index.'?application='.$first->id)->assertNotFound();
    $this->post($this->link, $this->params)->assertNotFound();
});

test('without consent an assigned recruiter can work a numbered card but cannot read the application', function () {
    $entry = ($this->send)();
    expect($entry->share_with_recruiter)->toBeFalse();
    $this->post($this->link, $this->params)->assertSessionHasNoErrors()->assertSessionHas('notice');
    $card = PipelineEntry::sole();
    $details = route('employer.pipeline.show', $card);
    expect($card->stage->value)->toBe('interested')->and($card->activities()->count())->toBe(2)
        ->and($card->candidate_profile_id)->toBeNull()->and($card->assigned_to)->toBe($this->recruiter->id);
    $this->get(route('employer.pipeline.index'))->assertOk()->assertSee('Casey Candidate');
    $this->get($details)->assertOk()->assertSee('View application');
    $this->get($this->index.'?pipeline=assigned')->assertSee('Casey Candidate')->assertSee('Open card');
    $this->post($this->link, $this->params)->assertSessionHasErrors('revision');
    $this->actingAs($this->recruiter)->get(route('employer.pipeline.index'))->assertOk()
        ->assertSee('Applicant #'.$entry->id)->assertDontSee('Casey Candidate');
    $this->get($details)->assertOk()->assertDontSee('View application')->assertDontSee('Casey Candidate');
    $this->get($this->index)->assertDontSee('Diesel experience')->assertDontSee($this->candidate->email);
    $this->get($this->document)->assertNotFound();
    $this->patch(route('employer.applicants.review', $entry))->assertNotFound();
    $this->patchJson(route('employer.pipeline.assign', $card), ['revision' => $card->revision, 'assigned_to' => null])->assertForbidden();
    $this->patchJson(route('employer.pipeline.update', $card), ['revision' => $card->revision, 'stage' => 'interviewing'])->assertOk();
    $this->actingAs($this->candidate)->patch(route('candidate.submissions.withdraw', $entry))->assertSessionHasNoErrors();
    expect(PipelineEntry::count())->toBe(0);
    $this->actingAs($this->owner)->post($this->link, $this->params)->assertNotFound();
});

test('only the current authorized assignee gets opted-in details and a submitted resume', function () {
    CandidateProfile::forceCreate(['user_id' => $this->candidate->id, 'handle' => 'casey-private', 'display_name' => 'Hidden biography', 'visibility' => 'private']);
    $entry = ($this->send)(true);
    $this->actingAs($this->recruiter)->get($this->document)->assertNotFound();
    $this->actingAs($this->owner)->post($this->link, $this->params)->assertSessionHasNoErrors();
    $card = PipelineEntry::sole();
    $this->actingAs($this->recruiter)->get($this->index.'?pipeline=mine')->assertOk()->assertSee('Diesel experience')
        ->assertSee($this->candidate->email)->assertDontSee('Hidden biography')->assertDontSee('Update assignment');
    $this->get(route('employer.pipeline.show', $card))->assertSee('Casey Candidate')->assertDontSee('Hidden biography');
    $this->get($this->document.'?preview=1')->assertOk()->assertSee('Private CV');
    $this->get($this->document)->assertDownload('Advisor.pdf');
    $this->patch(route('employer.applicants.review', $entry))->assertSessionHas('notice');
    $this->actingAs($this->owner)->post($this->link, ['assigned_to' => null, 'revision' => $card->revision])->assertSessionHasNoErrors();
    $this->actingAs($this->recruiter)->get($this->document)->assertNotFound();
    $this->get(route('employer.pipeline.show', $card))->assertNotFound();
    $this->actingAs($this->owner)->post($this->link, ['assigned_to' => $this->recruiter->id, 'revision' => $card->refresh()->revision])->assertSessionHasNoErrors();
    $this->patch(route('employer.teams.role', $this->seat), ['role' => 'viewer'])->assertSessionHasNoErrors();
    $this->actingAs($this->recruiter)->get($this->document)->assertNotFound();
    expect($card->refresh()->assigned_to)->toBeNull();
});

test('linking reuses the sourced pipeline card and withdrawal keeps independent history', function () {
    $profile = CandidateProfile::forceCreate(['user_id' => $this->candidate->id, 'handle' => 'casey-tech', 'display_name' => 'Public technician', 'visibility' => 'public']);
    $entry = ($this->send)(true);
    $card = PipelineEntry::forceCreate(['employer_id' => $this->company->id, 'user_id' => $this->owner->id, 'candidate_profile_id' => $profile->id, 'job_listing_id' => $this->job->id, 'stage' => 'offer']);
    $card->record(note: 'Independent private note');
    $this->post($this->link, $this->params)->assertSessionHasNoErrors();
    expect(PipelineEntry::sole()->stage->value)->toBe('offer')->and($card->refresh()->application_submission_id)->toBe($entry->id);
    $this->actingAs($this->candidate)->patch(route('candidate.submissions.withdraw', $entry))->assertSessionHasNoErrors();
    expect($card->refresh()->application_submission_id)->toBeNull()->and($card->activities()->first()->note)->toBe('Independent private note');
    $this->actingAs($this->recruiter)->get($this->document)->assertNotFound();
    $this->get(route('employer.pipeline.show', $card))->assertSee('Public technician')->assertDontSee('Casey Candidate')->assertDontSee('Independent private note');
});

test('applicant assignment rejects pending, viewer and unrelated members and inactive companies', function () {
    ($this->send)(true);
    $this->seat->forceFill(['accepted_at' => null])->save();
    $this->post($this->link, $this->params)->assertNotFound();
    $this->seat->forceFill(['accepted_at' => now(), 'role' => 'viewer'])->save();
    $this->post($this->link, $this->params)->assertNotFound();
    $this->seat->forceFill(['role' => 'recruiter', 'employer_id' => Employer::factory()->active()->for($this->owner)->create()->id])->save();
    $this->post($this->link, $this->params)->assertNotFound();
    $this->company->forceFill(['status' => EmployerStatus::Pending])->save();
    $this->post($this->link, ['assigned_to' => null] + $this->params)->assertNotFound();
    expect(PipelineEntry::count())->toBe(0);
});
