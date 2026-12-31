<?php

use App\Actions\SearchCandidates;
use App\Enums\NoticeTopic;
use App\Jobs\DeliverNotice;
use App\Models\CandidateCertification;
use App\Models\CandidateProfile;
use App\Models\Employer;
use App\Models\JobListing;
use App\Models\User;
use App\Notifications\PortalNotice;
use App\Services\AutomotiveMatch;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    $this->freezeSecond();
    $this->owner = User::factory()->create()->assignRole('candidate');
    $this->actingAs($this->owner);
    $this->library = route('candidate.certifications.index');
    $this->fields = ['kind' => 'ase', 'name' => 'ASE a5', 'visibility' => 'private', 'use_for_matching' => '1',
        'issued_on' => today()->subYear()->toDateString(), 'expires_on' => today()->addDays(30)->toDateString()];
    $this->pdf = "%PDF-1.4\nSecret card number\n%%EOF";
    $this->proof = fn () => UploadedFile::fake()->createWithContent('Secret.pdf', $this->pdf);
    $this->add = fn ($data = []) => $this->post($this->library, $data + $this->fields)->assertSessionHasNoErrors()->assertRedirect($this->library);
});

test('only the verified owner can read encrypted evidence or manage a certification', function () {
    $this->get($this->library)->assertOk()->assertSee('No certifications yet');
    ($this->add)(['file' => ($this->proof)()]);
    $item = CandidateCertification::sole();
    $url = route('candidate.certifications.file', $item);
    $path = $item->path;
    expect($item->label())->toBe('ASE A5')->and($item->shared_label)->toBeNull()
        ->and($item->getRawOriginal('filename'))->not->toContain('Secret.pdf')
        ->and(Storage::disk('local')->get($path))->not->toContain('Secret card number')
        ->and(Storage::disk('public')->allFiles())->toBeEmpty();
    $this->get($this->library)->assertOk()->assertSee('ASE A5')->assertSee('Secret.pdf')->assertDontSee($path);
    $this->get($url)->assertOk()->assertDownload('Secret.pdf')->assertContent($this->pdf)->assertHeaderContains('Cache-Control', 'no-store');
    $this->get($url.'?preview=1')->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertHeaderContains('Content-Disposition', 'inline');

    $this->actingAs(User::factory()->create()->assignRole('candidate'))->get($url)->assertNotFound();
    $this->put($this->library.'/'.$item->id, ['revision' => 1] + $this->fields)->assertNotFound();
    $this->delete($this->library.'/'.$item->id, ['revision' => 1])->assertNotFound();
    $this->actingAs(User::factory()->create()->assignRole('employer'))->get($url)->assertForbidden();
    $this->get($this->library)->assertForbidden();
    $this->actingAs(User::factory()->unverified()->create()->assignRole('candidate'))->get($url)->assertRedirect();
    $this->actingAs($this->owner)->put($this->library.'/'.$item->id,
        ['revision' => 1, 'file' => UploadedFile::fake()->image('card.png')] + $this->fields)->assertSessionHasNoErrors();
    Storage::disk('local')->assertMissing($path);
    $this->get($url.'?preview=1')->assertOk()->assertHeader('Content-Type', 'image/png');
    $next = $item->fresh()->path;
    $this->put($this->library.'/'.$item->id, ['revision' => 2, 'remove_file' => 1] + $this->fields)->assertSessionHasNoErrors();
    Storage::disk('local')->assertMissing($next);
    $this->get($url)->assertNotFound();
    $this->delete($this->library.'/'.$item->id, ['revision' => 3])->assertRedirect($this->library);
    $this->assertDatabaseCount('candidate_certifications', 0);
});

test('validation rejects malformed dates, unsupported files, duplicate codes and stale edits', function () {
    $this->post($this->library, ['kind' => 'fake', 'name' => 'X,Y', 'visibility' => 'anyone', 'issued_on' => '2099-12-12',
        'expires_on' => '2000-01-01'])
        ->assertSessionHasErrors(['kind', 'name', 'visibility', 'issued_on', 'expires_on']);
    $this->post($this->library, ['file' => UploadedFile::fake()->createWithContent('fake.pdf', 'This is a text file')] + $this->fields)
        ->assertSessionHasErrors('file');
    $this->post($this->library, ['file' => UploadedFile::fake()->create('large.pdf', 5121)] + $this->fields)->assertSessionHasErrors('file');
    $this->post($this->library, ['name' => 'not an ASE code'] + $this->fields)->assertSessionHasErrors('name');
    ($this->add)(['file' => ($this->proof)()]);
    $this->post($this->library, ['name' => 'A5'] + $this->fields)->assertSessionHasErrors('name');
    $item = CandidateCertification::sole();
    $this->put($this->library.'/'.$item->id, ['revision' => 2, 'visibility' => 'profile'] + $this->fields)->assertSessionHasErrors('revision');
    $this->delete($this->library.'/'.$item->id, ['revision' => 0])->assertSessionHasErrors('revision');
    expect($item->fresh()->visibility)->toBe('private');
    $this->owner->delete();
    Storage::disk('local')->assertMissing($item->path);
    $this->assertDatabaseCount('candidate_certifications', 0);
});

test('profile audiences and both directory searches see only current shared labels', function () {
    $profile = CandidateProfile::forceCreate(['user_id' => $this->owner->id, 'handle' => 'test-tech', 'display_name' => 'Example Technician',
        'visibility' => 'public', 'discoverable' => true, 'credentials' => 'Legacy license']);
    ($this->add)(['name' => 'A9']);
    ($this->add)(['visibility' => 'profile', 'file' => ($this->proof)()]);
    ($this->add)(['kind' => 'manufacturer', 'visibility' => 'employers', 'name' => 'Mazda Specialist']);
    ($this->add)(['name' => 'L1', 'visibility' => 'profile', 'expires_on' => today()->subDay()->toDateString()]);
    $this->get(route('candidate.profile.preview'))->assertOk()->assertSee('Mazda Specialist')->assertDontSee('ASE A9');
    auth()->logout();
    $this->get($profile->url())->assertOk()->assertSee('Legacy license')->assertSee('ASE A5')->assertDontSee('ASE A9')
        ->assertDontSee('Mazda Specialist')->assertDontSee('ASE L1')->assertDontSee('Secret.pdf')->assertDontSee($this->fields['expires_on']);
    $search = fn ($term) => route('candidates.index', ['q' => $term]);
    $this->get($search('ASE A5'))->assertSee('Example Technician');
    $this->get($search('Mazda'))->assertDontSee('Example Technician');
    $employer = User::factory()->create()->assignRole('employer');
    $this->actingAs($employer)->get($profile->url())->assertDontSee('Mazda Specialist');
    Employer::factory()->for($employer)->active()->create();
    $this->get($profile->url())->assertSee('Mazda Specialist')->assertDontSee('ASE A9')->assertDontSee('Secret.pdf');
    $this->get($search('Mazda'))->assertSee('Example Technician');
    $lookup = fn ($term) => (new SearchCandidates)->results($employer, ['credentials' => $term])->exists();
    expect($lookup('Mazda, A5'))->toBeTrue()->and($lookup('A9'))->toBeFalse()->and($lookup('L1'))->toBeFalse();
    $shared = CandidateCertification::where('shared_label', 'Mazda Specialist')->sole();
    $this->actingAs($this->owner)->put($this->library.'/'.$shared->id, [
        'revision' => 1, 'kind' => 'manufacturer', 'name' => 'Mazda Specialist', 'visibility' => 'private',
    ])->assertSessionHasNoErrors();
    expect($shared->fresh()->shared_label)->toBeNull();
    $this->actingAs($employer)->get($profile->url())->assertDontSee('Mazda Specialist');
    expect($lookup('Mazda'))->toBeFalse()->and($lookup('A5'))->toBeTrue();
    $profile->forceFill(['visibility' => 'private'])->save();
    $this->get($profile->url())->assertNotFound();
    expect($lookup('A5'))->toBeFalse();
});

test('managed certifications replace only equivalent preferences and expire after the indicated day', function () {
    $prefs = route('candidate.recommendations.update');
    $this->put($prefs, ['ase_certifications' => 'A5, A6', 'specialties' => 'Diagnostics'])->assertSessionHasNoErrors();
    $this->get($this->library)->assertSee('From job preferences');
    ($this->add)(['expires_on' => today()->toDateString()]);
    $item = CandidateCertification::sole();
    $this->owner->refresh();
    expect($this->owner->recommendation_preferences['ase_certifications'])->toBe(['A6'])
        ->and($this->owner->recommendation_preferences['specialties'])->toBe(['Diagnostics']);
    $job = JobListing::factory()->published()->remote()->create(['ase_certifications' => ['A5', 'A6']]);
    $this->get($job->publicUrl())->assertOk()->assertSee('Required ASE certifications (A5, A6)');
    $this->get(route('candidate.recommendations.index'))->assertOk()->assertSee('Required ASE certifications (A5, A6)');
    $this->travel(1)->day();
    $this->put($prefs, ['ase_certifications' => 'ASE A5,A6'])->assertSessionHasNoErrors();
    $this->get($job->publicUrl())->assertSee('Review requirements')->assertSee('Required ASE certifications (A5)');
    $this->put($this->library.'/'.$item->id, ['revision' => 1, 'use_for_matching' => 0] + $this->fields)->assertSessionHasNoErrors();
    expect(AutomotiveMatch::forCandidate($this->owner->refresh())['ase_certifications'])->toBe(['A6']);
    ($this->add)(['kind' => 'manufacturer', 'name' => 'Ford Senior Master', 'expires_on' => null]);
    expect(AutomotiveMatch::forCandidate($this->owner)['manufacturer_certifications'])->toBe(['Ford Senior Master']);
});

test('reminders deduplicate by renewal date, honor preferences and skip stale deliveries', function () {
    Notification::fake();
    ($this->add)();
    $item = CandidateCertification::sole();
    $this->get(route('notifications.preferences'))->assertSee('Certification expiration reminders');
    $this->artisan('notifications:remind --dry-run')->assertSuccessful();
    expect($this->owner->notifications()->count())->toBe(0);
    $this->artisan('notifications:remind')->assertSuccessful();
    $this->artisan('notifications:remind')->assertSuccessful();
    $notice = $this->owner->notifications()->sole();
    expect($notice->topic)->toBe(NoticeTopic::Certifications->value)->and($notice->inbox)->toBeTruthy();
    (new DeliverNotice($notice->id))->handle();
    Notification::assertSentTo($this->owner, PortalNotice::class);
    $this->travel(23)->days();
    expect(CandidateCertification::sendReminders(false))->toBe(1);
    $seven = $this->owner->notifications()->whereKeyNot($notice->id)->sole();
    $this->put($this->library.'/'.$item->id, ['revision' => 1, 'expires_on' => today()->addDays(30)->toDateString()] + $this->fields)->assertSessionHasNoErrors();
    (new DeliverNotice($seven->id))->handle();
    expect($seven->fresh()->mail_status)->toBe('skipped');
    $this->owner->forceFill(['notification_preferences' => ['certification_expiry' => ['mail' => false, 'inbox' => true]]])->save();
    expect(CandidateCertification::sendReminders(false))->toBe(1);
    $this->travel(29)->days();
    expect(CandidateCertification::sendReminders(false))->toBe(1)->and($this->owner->notifications()->whereNull('mail_status')->count())->toBe(2);
    $this->owner->forceFill(['notification_preferences' => ['certification_expiry' => ['mail' => false, 'inbox' => false]]])->save();
    $this->travel(1)->day();
    expect(CandidateCertification::sendReminders(false))->toBe(0);
});
