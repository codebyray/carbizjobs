<?php

use App\Models\CandidateProfile;
use App\Models\Employer;
use App\Models\PortfolioProject;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Storage::fake('local');
    Storage::fake('public');
    $this->owner = User::factory()->create()->assignRole('candidate');
    $this->actingAs($this->owner);
    $this->library = route('candidate.portfolio.index');
    $this->fields = ['title' => 'Restored a damaged fender', 'description' => 'Shaped and prepped the panel.',
        'skills' => 'Body work, Painting, Painting', 'tools' => 'Hammer, Dolly', 'result' => 'Consistent panel gaps', 'completed' => '2025-02', 'revision' => 0];
    $this->profile = fn () => CandidateProfile::forceCreate(['user_id' => $this->owner->id, 'handle' => 'alex-park',
        'display_name' => 'Alex Park', 'headline' => 'Body technician', 'intro' => 'Collision repair', 'visibility' => 'public']);
    $this->createProject = function () {
        $this->post($this->library, $this->fields + ['before_photo' => UploadedFile::fake()->image('my-camera.png', 1800, 900),
            'after_photo' => UploadedFile::fake()->image('fixed.jpg', 500, 400)])->assertSessionHasNoErrors()->assertRedirect($this->library);

        return PortfolioProject::sole();
    };
});

test('a free private project works before profile creation and images are normalized on the private disk', function () {
    $this->get($this->library)->assertOk()->assertSee('Create my first project');
    $this->get(route('candidate.portfolio.create'))->assertOk()->assertSee('Save private project');
    $project = ($this->createProject)();
    expect($project->visibility)->toBe('private')->and($project->details['skills'])->toBe(['Body work', 'Painting'])
        ->and($project->getRawOriginal('title'))->not->toContain('fender')
        ->and($project->getRawOriginal('details'))->not->toContain('Painting');
    $this->get($this->library)->assertSee('Consistent panel gaps')->assertSee('February 2025')->assertSee('Only me')->assertDontSee('my-camera.png');
    $this->get(route('candidate.portfolio.edit', $project))->assertOk()->assertSee('Hammer, Dolly');
    $photo = $this->get(route('candidate.portfolio.photo', [$project, $project->before_photo]))
        ->assertOk()->assertHeader('Content-Type', 'image/jpeg')->assertHeader('Cache-Control', 'no-store, private');
    $size = getimagesizefromstring($photo->streamedContent());
    expect([$size[0], $size[1], $size['mime']])->toBe([1600, 800, 'image/jpeg'])
        ->and(Storage::disk('public')->allFiles())->toBeEmpty();
    $this->patch(route('candidate.portfolio.visibility', $project), ['revision' => 1, 'visibility' => 'profile'])->assertSessionHasErrors('visibility');
    $profile = ($this->profile)();
    $this->get($profile->url())->assertDontSee('damaged fender');
    $this->get(route('candidate.profile.preview'))->assertDontSee('damaged fender');
});

test('project and profile audiences protect both the card and direct photo links on every request', function () {
    $profile = ($this->profile)();
    $project = ($this->createProject)();
    $employer = User::factory()->create()->assignRole('employer');
    $url = route('candidates.portfolio.photo', [$profile->handle, $project, $project->before_photo]);
    $share = route('candidate.portfolio.visibility', $project);
    $this->patch($share, ['revision' => 1, 'visibility' => 'employers'])->assertSessionHasNoErrors();
    $this->get(route('candidate.profile.preview'))->assertSee('damaged fender')->assertSee('Approved employers');
    $this->actingAs($employer)->get($profile->url())->assertDontSee('damaged fender');
    $this->get($url)->assertNotFound();
    Employer::factory()->active()->for($employer)->create();
    $this->get($profile->url())->assertSee('damaged fender')->assertSee($url);
    $this->get($url)->assertOk();
    auth()->logout();
    $this->get($profile->url())->assertDontSee('damaged fender');
    $this->get($url)->assertNotFound();
    $this->actingAs($this->owner)->patch($share, ['revision' => 2, 'visibility' => 'profile'])->assertSessionHasNoErrors();
    auth()->logout();
    $this->get($profile->url())->assertSee('damaged fender')->assertSee('Body work')->assertSee($url);
    $this->get($url)->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')->assertHeader('Cache-Control', 'no-store, private');
    $profile->forceFill(['visibility' => 'employers'])->save();
    $this->get($url)->assertNotFound();
    $this->actingAs($employer)->get($url)->assertOk();
    $profile->forceFill(['visibility' => 'private'])->save();
    $this->get($url)->assertNotFound();
    $profile->forceFill(['visibility' => 'public'])->save();
    $this->actingAs($this->owner)->patch($share, ['revision' => 3, 'visibility' => 'private'])->assertSessionHasNoErrors();
    $this->actingAs($employer)->get($url)->assertNotFound();
    $this->get($profile->url())->assertDontSee('damaged fender');
});

test('another candidate cannot read, change, link or delete private work', function () {
    $project = ($this->createProject)();
    $other = User::factory()->create()->assignRole('candidate');
    $profile = CandidateProfile::forceCreate(['user_id' => $other->id, 'display_name' => 'Other', 'handle' => 'other', 'visibility' => 'public']);
    $this->actingAs($other)->get($this->library)->assertDontSee('damaged fender');
    $this->get(route('candidate.portfolio.edit', $project))->assertNotFound();
    $this->get(route('candidate.portfolio.photo', [$project, $project->after_photo]))->assertNotFound();
    $this->put(route('candidate.portfolio.update', $project), ['revision' => 1] + $this->fields)->assertNotFound();
    $this->patch(route('candidate.portfolio.visibility', $project), ['revision' => 1, 'visibility' => 'profile'])->assertNotFound();
    $this->delete(route('candidate.portfolio.destroy', $project), ['revision' => 1])->assertNotFound();
    $project->forceFill(['visibility' => 'profile'])->save();
    $this->get(route('candidates.portfolio.photo', [$profile->handle, $project, $project->after_photo]))->assertNotFound();
    $this->actingAs(User::factory()->create()->assignRole('employer'))->get($this->library)->assertForbidden();
});

test('edits reject stale revisions and clean up replaced, removed and deleted images', function () {
    $project = ($this->createProject)();
    $update = route('candidate.portfolio.update', $project);
    $disk = Storage::disk('local');
    $previous = $project->photoIds();
    $this->put($update, ['revision' => 1, 'before_photo' => UploadedFile::fake()->image('new.png', 200, 300), 'remove_after_photo' => 1] + $this->fields)->assertSessionHasNoErrors();
    $project->refresh();
    foreach ($previous as $id) {
        $disk->assertMissing($project->path($id));
        $this->get(route('candidate.portfolio.photo', [$project, $id]))->assertNotFound();
    }
    expect($project->after_photo)->toBeNull()->and($project->revision)->toBe(2);
    $this->put($update, ['revision' => 1, 'after_photo' => UploadedFile::fake()->image('stale.png', 120, 120)] + $this->fields)->assertSessionHasErrors('revision');
    $this->patch(route('candidate.portfolio.visibility', $project), ['revision' => 1, 'visibility' => 'private'])->assertSessionHasErrors('revision');
    $this->delete($update, ['revision' => 1])->assertSessionHasErrors('revision');
    expect($disk->allFiles('portfolio'))->toHaveCount(1);
    $this->delete($update, ['revision' => 2])->assertSessionHasNoErrors();
    $this->assertModelMissing($project);
    expect($disk->allFiles('portfolio'))->toBeEmpty();
    $next = ($this->createProject)();
    $this->owner->delete();
    $this->assertModelMissing($next);
    expect($disk->allFiles('portfolio'))->toBeEmpty();
});

test('invalid projects cannot auto-publish, bypass the limit or save unsafe photos', function () {
    $this->post($this->library, ['visibility' => 'profile', 'before_photo' => UploadedFile::fake()->create('attack.svg', 10, 'image/svg+xml'),
        'after_photo' => UploadedFile::fake()->image('big.jpg', 150, 150)->size(4097), 'completed' => today()->addYear()->format('Y-m')] + $this->fields)
        ->assertSessionHasErrors(['visibility', 'before_photo', 'after_photo', 'completed']);
    $this->post($this->library, ['tools' => implode(',', range(1, 13))] + $this->fields)->assertSessionHasErrors('tools');
    expect(Storage::disk('local')->allFiles('portfolio'))->toBeEmpty();
    for ($i = 0; $i < PortfolioProject::LIMIT; $i++) {
        $this->post($this->library, $this->fields)->assertSessionHasNoErrors();
    }
    $this->post($this->library, $this->fields)->assertSessionHasErrors('title');
    expect(PortfolioProject::count())->toBe(PortfolioProject::LIMIT);
});
