<?php

use App\Models\CandidateProfile;
use App\Models\Employer;
use App\Models\PlatformSetting;
use App\Models\State;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    State::insert(['code' => 'CA', 'name' => 'California']);
    Storage::fake('local');
    $this->member = User::factory()->create()->assignRole('candidate');
    $this->employer = User::factory()->create()->assignRole('employer');
    $this->edit = route('candidate.profile.edit');
    $this->share = route('candidate.profile.visibility');
    $this->directory = route('candidates.index');
    $this->page = route('candidates.show', 'alex-rivera');
    $this->photo = route('candidates.photo', 'alex-rivera');
    $this->fields = [
        'revision' => 0, 'handle' => '@Alex-Rivera', 'display_name' => 'Alex Rivera', 'headline' => 'Master technician',
        'intro' => 'I restore vintage cars.', 'city' => 'Moreno Valley', 'state_code' => 'CA', 'availability' => 'open', 'workplace' => 'onsite',
        'skills' => 'Diagnostics, Diesel', 'dream_job' => 'Service manager', 'website' => 'https://example.org/alex',
        'experience' => [
            ['title' => 'Hidden job', 'company' => 'Secret employer', 'show_company' => 1],
            ['title' => 'Technician II', 'company' => 'Hidden employer', 'visible' => 1],
            ['title' => 'Shop lead', 'company' => 'Visible employer', 'visible' => 1, 'show_company' => 1],
        ],
    ];
    $this->actingAs($this->member);
});

test('a draft is private and its preview only includes chosen fields and roles', function () {
    $this->get($this->edit)->assertOk()->assertSee('Save private draft');
    $this->put($this->edit, ['visibility' => 'public', 'discoverable' => 1, 'indexable' => 1, 'photo' => UploadedFile::fake()->image('portrait.png', 300, 200)] + $this->fields)->assertSessionHasNoErrors();
    $profile = CandidateProfile::sole();
    expect($profile->visibility)->toBe('private')->and($profile->handle)->toBe('alex-rivera')->and($profile->url())->toContain('/candidates/@alex-rivera');
    $this->get($this->edit)->assertOk()->assertSee('Update visibility');
    $this->get(route('candidate.profile.preview'))->assertOk()->assertSee('Technician II')->assertSee('Visible employer')->assertDontSee('Hidden job')->assertDontSee('Hidden employer')->assertDontSee('Secret employer')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    $this->get(route('candidate.profile.photo'))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    $this->get($this->page)->assertNotFound();
    $this->actingAs($this->employer)->get($this->edit)->assertForbidden();
    $this->patch($this->share, ['revision' => 1, 'visibility' => 'public'])->assertForbidden();
    auth()->logout();
    $this->get($this->photo)->assertNotFound();
    $this->get($this->directory)->assertOk()->assertDontSee('Alex Rivera');
});

test('public links, directory discovery and search engine indexing are independent', function () {
    $this->put($this->edit, $this->fields)->assertSessionHasNoErrors();
    $this->patch($this->share, ['revision' => 1, 'visibility' => 'public'])->assertSessionHas('notice');
    auth()->logout();
    $this->get($this->page)->assertOk()->assertSee('Copy profile link')->assertDontSee($this->member->email)->assertDontSee('Hidden employer')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    $this->get($this->directory)->assertDontSee('Alex Rivera');
    $this->get(route('sitemap'))->assertOk()->assertDontSee($this->page);
    $this->actingAs($this->member)->patch($this->share, ['revision' => 2, 'visibility' => 'public', 'discoverable' => 1, 'indexable' => 1])->assertSessionHasNoErrors();
    auth()->logout();
    $this->get($this->page)->assertOk()->assertHeaderMissing('X-Robots-Tag')->assertDontSee('noindex');
    $this->get(route('sitemap'))->assertOk()->assertSee($this->page);
    $this->get($this->directory.'?q=diesel&city=Moreno&state=CA&workplace=onsite&availability=open')->assertOk()->assertSee('Alex Rivera')->assertDontSee('Secret employer')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    $this->get($this->directory.'?q=Secret')->assertDontSee('Alex Rivera');
    $this->get($this->directory.'?state=WA')->assertDontSee('Alex Rivera');
    PlatformSetting::whereKey(1)->update(['options' => ['candidate_directory' => false]]);
    $this->get($this->directory)->assertNotFound();
    $this->get($this->page)->assertOk()->assertDontSee('Browse candidates');
    $this->member->removeRole('candidate');
    $this->get($this->page)->assertNotFound();
    $this->get(route('sitemap'))->assertDontSee($this->page);
});

test('employer access requires an approved company and withdrawal protects photos and directory results immediately', function () {
    $this->put($this->edit, ['photo' => UploadedFile::fake()->image('alex.jpg', 200, 250)] + $this->fields)->assertSessionHasNoErrors();
    $this->patch($this->share, ['revision' => 1, 'visibility' => 'employers', 'discoverable' => 1, 'indexable' => 1])->assertSessionHasNoErrors();
    expect(CandidateProfile::sole()->indexable)->toBeFalse();
    auth()->logout();
    $this->get($this->page)->assertNotFound();
    $this->get($this->photo)->assertNotFound();
    $this->get($this->directory)->assertDontSee('Alex Rivera');
    $this->actingAs($this->employer)->get($this->page)->assertNotFound();
    Employer::factory()->active()->for($this->employer)->create();
    $this->get($this->page)->assertOk()->assertDontSee('Copy profile link')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    $this->get($this->photo)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    $this->get($this->directory)->assertSee('Alex Rivera');
    $this->actingAs($this->member)->patch($this->share, ['revision' => 2, 'visibility' => 'private', 'discoverable' => 1, 'indexable' => 1])->assertSessionHasNoErrors();
    $this->actingAs($this->employer)->get($this->photo)->assertNotFound();
    $this->get($this->page)->assertNotFound();
    $this->get($this->directory)->assertDontSee('Alex Rivera');
    expect(CandidateProfile::sole()->discoverable)->toBeFalse();
});

test('handles are stable and unique and sharing requires a complete profile and current revision', function () {
    $this->put($this->edit, ['handle' => 'admin'] + $this->fields)->assertSessionHasErrors('handle');
    $this->put($this->edit, ['website' => 'javascript:alert(1)'] + $this->fields)->assertSessionHasErrors('website');
    $this->put($this->edit, ['intro' => null] + $this->fields)->assertSessionHasNoErrors();
    $this->patch($this->share, ['revision' => 1, 'visibility' => 'public'])->assertSessionHasErrors('visibility');
    $this->put($this->edit, ['revision' => 1, 'handle' => 'new-name'] + $this->fields)->assertSessionHasErrors('handle');
    $this->put($this->edit, ['revision' => 1] + array_diff_key($this->fields, ['handle' => 1]))->assertSessionHasNoErrors();
    $this->patch($this->share, ['revision' => 1, 'visibility' => 'public'])->assertSessionHasErrors('revision');
    $this->actingAs(User::factory()->create()->assignRole('candidate'))->put($this->edit, $this->fields)->assertSessionHasErrors('handle');
    expect(CandidateProfile::sole()->visibility)->toBe('private');
});

test('revoking indexing removes an existing page from the sitemap without hiding its directory entry', function () {
    $this->put($this->edit, $this->fields)->assertSessionHasNoErrors();
    $this->patch($this->share, ['revision' => 1, 'visibility' => 'public', 'discoverable' => 1, 'indexable' => 1])->assertSessionHasNoErrors();
    $this->get(route('sitemap'))->assertSee($this->page);
    $this->patch($this->share, ['revision' => 2, 'visibility' => 'public', 'discoverable' => 1])->assertSessionHasNoErrors();
    auth()->logout();

    $this->get($this->directory)->assertSee('Alex Rivera')->assertHeader('Cache-Control', 'no-store, private');
    $this->get($this->page)->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertHeader('Cache-Control', 'no-store, private')->assertHeader('Referrer-Policy', 'no-referrer');
    $this->get(route('sitemap'))->assertDontSee($this->page);
});
