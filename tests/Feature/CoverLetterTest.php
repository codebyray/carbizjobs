<?php

use App\Enums\LinkType;
use App\Models\ApplicationSubmission;
use App\Models\CoverLetter;
use App\Models\Employer;
use App\Models\ExternalJob;
use App\Models\JobListing;
use App\Models\JobSource;
use App\Models\User;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    $this->candidate = User::factory()->create()->assignRole('candidate');
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->company = Employer::factory()->active()->for($this->owner)->create(['name' => 'Mountain Motors']);
    $this->job = JobListing::factory()->published()->remote()->for($this->company)->create([
        'title' => 'Service advisor', 'link_type' => LinkType::OnSite,
    ]);
    $this->actingAs($this->candidate);
    $this->save = route('candidate.letters.save');
    $this->create = route('candidate.letters.create');
    $this->data = ['label' => 'Private application', 'target' => 'direct-'.$this->job->id, 'revision' => null,
        'content' => ['name' => 'Alex Park', 'title' => 'Service advisor', 'company' => 'Mountain Motors',
            'email' => 'private@example.test', 'body' => 'Reduced customer wait times.']];
});

test('draft labels, content and the associated listing are encrypted and owner scoped', function () {
    $result = $this->putJson($this->save, $this->data)->assertOk();
    $draft = CoverLetter::sole();
    expect($draft->content)->toEqual($this->data['content'])
        ->and($draft->getRawOriginal('label'))->not->toContain($draft->label)
        ->and($draft->getRawOriginal('content'))->not->toContain('Alex Park', 'Reduced customer')
        ->and($draft->getRawOriginal('target'))->not->toContain('direct-')
        ->and($draft->toArray())->not->toHaveKeys(['content', 'label', 'revision', 'target', 'user_id']);
    $this->get(route('candidate.letters.index'))->assertOk()->assertSee('Private application')->assertDontSee('Reduced customer');
    $this->getJson(route('candidate.letters.library'))->assertOk()->assertJsonPath('0.label', $draft->label)
        ->assertDontSee('private@example.test');
    $content = route('candidate.letters.content', $draft);
    $response = $this->getJson($content)->assertOk()->assertJsonPath('content.body', 'Reduced customer wait times.');
    expect($response->headers->get('Cache-Control'))->toContain('no-store');
    $this->actingAs(User::factory()->create()->assignRole('candidate'));
    $this->getJson(route('candidate.letters.library'))->assertExactJson([]);
    $this->getJson($content)->assertNotFound();
    $this->get($result->json('url'))->assertNotFound();
    $this->get($this->create.'?copy='.$draft->id)->assertNotFound();
    $this->putJson($result->json('saveUrl'), ['revision' => $draft->revision] + $this->data)->assertNotFound();
    $this->delete(route('candidate.letters.destroy', $draft), ['revision' => $draft->revision])->assertSessionHasErrors('revision');
    $this->actingAs($this->owner)->get($this->create)->assertForbidden();
    $this->getJson($content)->assertForbidden();
    $this->putJson($this->save, $this->data)->assertForbidden();
    expect(CoverLetter::count())->toBe(1);
});

test('editing, copying and removing a draft preserve unsaved copies and reject stale revisions', function () {
    $result = $this->putJson($this->save, $this->data)->assertOk();
    $draft = CoverLetter::sole();
    $this->get($this->create.'?copy='.$draft->id)->assertOk()->assertViewHas('config', fn ($config) => $config['revision'] === null
        && $config['id'] === null && $config['target'] === null && $config['label'] === 'Copy of Private application'
        && $config['content'] === $draft->content);
    $edit = ['revision' => $draft->revision, 'label' => 'New label'] + $this->data;
    $this->putJson($result->json('saveUrl'), $edit)->assertOk();
    $this->putJson($result->json('saveUrl'), $edit)->assertConflict();
    $this->delete(route('candidate.letters.destroy', $draft), ['revision' => $draft->revision])->assertSessionHasErrors('revision');
    expect(CoverLetter::sole()->label)->toBe('New label');
    $this->delete(route('candidate.letters.destroy', $draft), ['revision' => $draft->fresh()->revision])
        ->assertRedirect(route('candidate.letters.index'));
    expect(CoverLetter::count())->toBe(0);
});

test('active job details respect confidentiality and drafts survive listing expiry', function () {
    $url = $this->create.'?job='.$this->data['target'];
    $this->get($this->job->publicUrl())->assertOk()->assertSee('Write cover letter');
    $this->get($url)->assertOk()->assertViewHas('config', fn ($config) => $config['content']['title'] === 'Service advisor'
        && $config['content']['company'] === 'Mountain Motors');
    $this->job->update(['is_confidential' => true]);
    $this->get($url)->assertOk()->assertDontSee('Mountain Motors')
        ->assertViewHas('config', fn ($config) => $config['content']['company'] === '');
    $edit = $this->putJson($this->save, $this->data)->assertOk()->json('url');
    $this->job->forceFill(['published_at' => now()->subWeek(), 'expires_at' => now()->subDay()])->save();
    $this->get($url)->assertNotFound();
    $this->putJson($this->save, $this->data)->assertNotFound();
    $this->get($edit)->assertOk()->assertSee('original listing is unavailable')->assertDontSee('Open Quick Apply');
    $partner = ExternalJob::factory()->for(JobSource::factory()->create(['is_enabled' => true]), 'source')->create([
        'title' => 'Parts manager', 'company_name' => 'Partner Garage', 'workplace' => 'remote', 'city' => null, 'zip_code' => null, 'state_code' => null,
    ]);
    $this->get($this->create.'?job=partner-'.$partner->id)->assertOk()->assertDontSee('Open Quick Apply')
        ->assertViewHas('config', fn ($config) => $config['content']['company'] === 'Partner Garage');
});

test('malformed or oversized draft data stays out of storage and flashed inputs', function () {
    $this->put($this->save, $this->data)->assertStatus(415);
    $this->putJson($this->save, ['revision' => (string) Str::uuid()] + $this->data)->assertJsonValidationErrors('revision');
    $this->data['content'] = ['email' => 'invalid', 'body' => str_repeat('a', 4001), 'private_notes' => 'Do not save'];
    $this->putJson($this->save, $this->data)->assertJsonValidationErrors(['content.email', 'content.body', 'content'])
        ->assertSessionMissing('_old_input');
    expect(CoverLetter::count())->toBe(0);
});

test('Quick Apply receives only reviewed text and retains it after the source draft is deleted', function () {
    $this->putJson($this->save, $this->data)->assertOk();
    $draft = CoverLetter::sole();
    $apply = route('candidate.submissions.create', $this->job);
    $this->get($apply)->assertOk()->assertSee('Choose saved letter')->assertDontSee('Reduced customer')->assertDontSee($draft->label);
    $this->post($apply, ['experience' => 'Advisor', 'version' => $this->job->applicationVersion($this->candidate),
        'published_at' => $this->job->published_at->timestamp, 'consent' => '1', 'cover_letter' => 'Final reviewed text.'])->assertRedirect();
    $this->delete(route('candidate.letters.destroy', $draft), ['revision' => $draft->revision])->assertRedirect();
    $entry = ApplicationSubmission::sole();
    expect($entry->applicant['cover_letter'])->toBe('Final reviewed text.')
        ->and($entry->getRawOriginal('applicant'))->not->toContain('Final reviewed text.');
    $this->actingAs($this->owner)->get(route('employer.listings.show', $this->job))->assertOk()
        ->assertDontSee('Private application')->assertDontSee('private@example.test')->assertDontSee('Reduced customer');
});
