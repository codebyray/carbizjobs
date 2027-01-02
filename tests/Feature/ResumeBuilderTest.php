<?php

use App\Models\CandidateCertification;
use App\Models\CandidateProfile;
use App\Models\CandidateResume;
use App\Models\InterviewAnswer;
use App\Models\ResumeDraft;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->owner = User::factory()->create()->assignRole('candidate');
    $this->other = User::factory()->create()->assignRole('candidate');
    $this->actingAs($this->owner);
    $this->builder = route('candidate.resumes.builder');
    $this->sources = route('candidate.resumes.sources');
    $this->payload = ['revision' => null, 'content' => [
        'template' => 'modern', 'name' => 'Alex Park', 'email' => 'alex@example.com', 'summary' => 'Shop foreman',
        'skills' => 'Alignment', 'certifications' => 'ASE A5',
        'experience' => [['title' => 'Technician', 'company' => 'Private garage', 'period' => '2020 – Present']],
        'education' => [['title' => 'Trade program']], 'accomplishments' => [['description' => 'Trained six technicians']],
    ]];
});

test('the builder keeps a private encrypted draft separate from resume files and other candidates', function () {
    $this->get(route('candidate.resumes.index'))->assertSee($this->builder);
    $this->putJson($this->builder, $this->payload + ['user_id' => $this->other->id])->assertOk()->assertJsonStructure(['revision']);
    $draft = ResumeDraft::sole();
    expect($draft->user_id)->toBe($this->owner->id)
        ->and($draft->content)->toBe($this->payload['content'])
        ->and($draft->getRawOriginal('content'))->not->toContain('Shop foreman')
        ->and($draft->toArray())->not->toHaveKey('content')
        ->and($this->owner->resumes()->count())->toBe(0);
    $page = $this->get($this->builder)->assertOk()->assertSee('Shop foreman');
    expect($page->headers->get('Cache-Control'))->toContain('no-store');
    $this->actingAs($this->other)->get($this->builder)->assertOk()->assertDontSee('Shop foreman');
    $this->delete($this->builder, ['revision' => $draft->revision])->assertSessionHasErrors('revision');
    expect(ResumeDraft::count())->toBe(1);
    $this->owner->delete();
    expect(ResumeDraft::count())->toBe(0);
});

test('saving rejects stale edits and stale deletion even after starting over', function () {
    $first = $this->putJson($this->builder, $this->payload)->assertOk()->json('revision');
    $this->putJson($this->builder, $this->payload)->assertConflict();
    $this->payload['revision'] = $first;
    $this->payload['content']['template'] = 'compact';
    $latest = $this->putJson($this->builder, $this->payload)->assertOk()->json('revision');
    $this->putJson($this->builder, $this->payload)->assertConflict();
    $this->delete($this->builder, ['revision' => $first])->assertSessionHasErrors('revision');
    expect(ResumeDraft::sole()->content['template'])->toBe('compact');
    $this->delete($this->builder, ['revision' => $latest])->assertRedirect(route('candidate.resumes.index'));
    $this->putJson($this->builder, ['revision' => null] + $this->payload)->assertOk();
    $this->putJson($this->builder, $this->payload)->assertConflict();
});

test('imports are opt in, scoped to the owner and omit expired credentials, evidence and STAR answers', function () {
    CandidateProfile::forceCreate(['user_id' => $this->owner->id, 'handle' => 'alex-park', 'display_name' => 'Alex Park',
        'intro' => 'Body repair', 'city' => 'Denver', 'state_code' => 'CO', 'skills' => 'Welding, Painting',
        'training' => 'Auto body program', 'experience' => [['title' => 'Shop lead', 'visible' => false]]]);
    CandidateCertification::forceCreate(['user_id' => $this->owner->id, 'name' => 'A5', 'kind' => 'ase', 'visibility' => 'private', 'path' => 'private-evidence']);
    CandidateCertification::forceCreate(['user_id' => $this->owner->id, 'name' => 'Expired', 'kind' => 'manufacturer', 'expires_on' => today()->subDay()]);
    $example = ['title' => 'Improved workflow', 'competency' => 'technical', 'details' => ['action' => 'Trained peers', 'result' => 'Fewer repairs', 'reference' => 'Secret notes']];
    InterviewAnswer::forceCreate(['user_id' => $this->owner->id, 'kind' => 'accomplishment'] + $example);
    InterviewAnswer::forceCreate(['user_id' => $this->owner->id, 'kind' => 'star', 'title' => 'STAR narrative'] + $example);
    InterviewAnswer::forceCreate(['user_id' => $this->other->id, 'kind' => 'accomplishment', 'title' => 'Unrelated story'] + $example);
    $this->get($this->builder)->assertDontSee('Improved workflow')->assertDontSee('Shop lead');
    $sources = $this->getJson($this->sources)->assertOk()->assertJsonPath('skills', ['Welding', 'Painting'])
        ->assertJsonPath('certifications', ['ASE A5'])->assertJsonPath('education.0.description', 'Auto body program')
        ->assertJsonPath('experience', [['title' => 'Shop lead']])->assertJsonPath('location', 'Denver, CO')
        ->assertJsonPath('accomplishments', [['title' => 'Improved workflow', 'description' => "Trained peers\nFewer repairs"]])
        ->assertDontSee('private-evidence')->assertDontSee('Secret notes');
    expect($sources->headers->get('Cache-Control'))->toContain('no-store');
    $this->actingAs($this->other)->getJson($this->sources)->assertJsonPath('experience', [])->assertJsonPath('certifications', [])
        ->assertDontSee('Improved workflow');
    expect(ResumeDraft::count())->toBe(0);
});

test('drafts enforce the allowed content and size limits without flashing personal details', function () {
    $this->put($this->builder, $this->payload)->assertStatus(415);
    $this->payload['content']['email'] = 'invalid';
    $this->payload['content']['template'] = 'unknown';
    $this->payload['content']['experience'][0]['path'] = 'unwanted';
    $this->payload['content']['education'] = array_fill(0, 13, ['title' => 'Test']);
    $this->payload['content']['accomplishments'][0]['description'] = str_repeat('x', 2001);
    $this->putJson($this->builder, $this->payload)->assertUnprocessable()
        ->assertJsonValidationErrors(['content.email', 'content.template', 'content.experience.0', 'content.education', 'content.accomplishments.0.description'])
        ->assertSessionMissing('_old_input');
    expect(ResumeDraft::count())->toBe(0);
});

test('only verified candidates can access the builder and its sources', function () {
    foreach (['employer', 'admin'] as $role) {
        $this->actingAs(User::factory()->create()->assignRole($role));
        $this->get($this->builder)->assertForbidden();
        $this->getJson($this->sources)->assertForbidden();
        $this->putJson($this->builder, $this->payload)->assertForbidden();
        $this->delete($this->builder)->assertForbidden();
    }
    $this->actingAs(User::factory()->unverified()->create()->assignRole('candidate'))->getJson($this->sources)->assertForbidden();
});

test('independent versions preserve private names, ordering, hidden entries and revision checks', function () {
    $this->payload['label'] = 'Service advisor';
    $this->payload['content']['order'] = array_reverse(ResumeDraft::SECTIONS);
    $this->payload['content']['hidden'] = ['experience', 'skills'];
    $this->putJson($this->builder, $this->payload)->assertOk();
    $original = ResumeDraft::sole();
    $duplicate = route('candidate.resumes.duplicate');
    $revision = ['revision' => $original->revision];
    $this->post($duplicate, $revision)->assertRedirect();
    $copy = $this->owner->resumeDrafts()->latest('id')->first();
    expect($copy->revision)->not->toBe($original->revision)
        ->and($copy->content)->toBe($original->content)
        ->and($copy->label)->toBe('Copy of Service advisor')
        ->and($copy->getRawOriginal('label'))->not->toContain('Service advisor');
    $this->payload['content']['hidden'] = [];
    $this->payload['label'] = 'Technician';
    $this->putJson($this->builder, ['revision' => $copy->revision] + $this->payload)->assertOk();
    $this->post($duplicate, ['revision' => $copy->revision])->assertSessionHasErrors('revision');
    $this->get($this->builder.'?version='.$copy->id)->assertSee('Technician');
    expect($original->fresh()->content['hidden'])->toBe(['experience', 'skills'])
        ->and($copy->fresh()->content['hidden'])->toBe([]);
    $this->actingAs($this->other)->get($this->builder.'?version='.$original->id)->assertNotFound();
    $this->post($duplicate, $revision)->assertSessionHasErrors('revision');
    $this->putJson($this->builder, $revision + $this->payload)->assertConflict();
    $this->get(route('candidate.resumes.index'))->assertViewHas('versions', fn ($versions) => $versions->isEmpty());
    expect(ResumeDraft::count())->toBe(2);
});

test('the layout must list each section once and draft capacity is separate from library capacity', function () {
    $bad = $this->payload;
    $bad['label'] = str_repeat('x', 81);
    $bad['content']['order'] = array_fill(0, 6, 'experience');
    $bad['content']['hidden'] = ['email'];
    $this->putJson($this->builder, $bad)->assertJsonValidationErrors(['label', 'content.order.0', 'content.hidden.0']);
    $bad['content']['order'] = ['skills'];
    $this->putJson($this->builder, $bad)->assertJsonValidationErrors('content.order');
    foreach (range(1, ResumeDraft::VERSIONS) as $i) {
        $this->putJson($this->builder, ['create' => true, 'label' => 'Version '.$i] + $this->payload)->assertOk();
    }
    $this->putJson($this->builder, ['create' => true] + $this->payload)->assertJsonValidationErrors('label');
    $revision = ['revision' => $this->owner->resumeDrafts()->first()->revision];
    $this->post(route('candidate.resumes.duplicate'), $revision)->assertSessionHasErrors('label');
    $this->putJson($this->builder, $revision + $this->payload)->assertOk();
    expect($this->owner->resumes()->count())->toBe(0);
});

test('publishing uses the owned draft, checks both revisions and preserves independent encrypted files', function () {
    Storage::fake('local');
    $url = route('candidate.resumes.publish');
    $pdf = fn () => UploadedFile::fake()->createWithContent('resume.pdf', "%PDF-1.4\nCandidate information\n%%EOF");
    $this->putJson($this->builder, ['label' => 'Sales'] + $this->payload)->assertOk();
    $draft = ResumeDraft::sole();
    $fields = ['revision' => $draft->revision, 'selection' => null];
    $this->actingAs($this->other)->postJson($url, ['file' => $pdf()] + $fields)->assertJsonValidationErrors('revision');
    $this->actingAs($this->owner)->postJson($url, ['file' => UploadedFile::fake()->createWithContent('bad.pdf', 'invalid')] + $fields)
        ->assertJsonValidationErrors('file');
    $this->postJson($url, ['file' => $pdf()] + $fields)->assertOk();
    $file = CandidateResume::sole();
    $key = $file->selectionKey();
    expect($file->label)->toBe('Sales')->and($file->is_default)->toBeTrue()
        ->and($file->resume_draft_id)->toBe($draft->id)
        ->and(Storage::disk('local')->get($file->path))->not->toContain('Candidate information');
    $this->postJson($url, ['file' => $pdf()] + $fields)->assertJsonValidationErrors('selection');
    $fields['selection'] = $key;
    $this->putJson($this->builder, ['label' => 'Sales manager', 'revision' => $draft->revision] + $this->payload)->assertOk();
    $this->get(route('candidate.resumes.index'))->assertSee('PDF needs updating');
    $this->postJson($url, ['file' => $pdf()] + $fields)->assertJsonValidationErrors('revision');
    $fields['revision'] = $draft->refresh()->revision;
    $this->postJson($url, ['file' => $pdf()] + $fields)->assertOk();
    expect($file->refresh()->selectionKey())->not->toBe($key)
        ->and($file->label)->toBe('Sales manager')->and($file->is_default)->toBeTrue();
    $this->delete($this->builder, ['revision' => $draft->revision])->assertSessionHasNoErrors();
    expect($file->refresh()->resume_draft_id)->toBeNull();
    $this->get(route('candidate.resumes.file', $file))->assertOk()->assertDownload('resume.pdf');
});

test('manual replacement detaches the source version and publishing respects a full library', function () {
    Storage::fake('local');
    $pdf = fn () => UploadedFile::fake()->createWithContent('resume.pdf', "%PDF-1.4\nPrivate resume\n%%EOF");
    $url = route('candidate.resumes.publish');
    $revision = $this->putJson($this->builder, $this->payload)->json('revision');
    $this->postJson($url, ['revision' => $revision, 'selection' => null, 'file' => $pdf()])->assertOk();
    $file = CandidateResume::sole();
    $selection = $file->selectionKey();
    $this->put(route('candidate.resumes.update', $file), ['label' => 'Replacement', 'file' => $pdf()])->assertSessionHasNoErrors();
    expect($file->refresh()->resume_draft_id)->toBeNull()->and($file->draft_revision)->toBeNull();
    $this->postJson($url, compact('revision', 'selection') + ['file' => $pdf()])->assertJsonValidationErrors('selection');
    foreach (range(2, CandidateResume::LIMIT) as $i) {
        $this->post(route('candidate.resumes.store'), ['file' => $pdf(), 'label' => 'File '.$i])->assertSessionHasNoErrors();
    }
    $this->postJson($url, ['revision' => $revision, 'selection' => null, 'file' => $pdf(), 'default' => true])->assertJsonValidationErrors('file');
    expect($file->refresh()->is_default)->toBeTrue()->and($file->label)->toBe('Replacement');
});
