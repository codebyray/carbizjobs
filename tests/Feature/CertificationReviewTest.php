<?php

use App\Models\CandidateCertification;
use App\Models\CandidateProfile;
use App\Models\CertificationReview;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->freezeSecond();
    $this->candidate = User::factory()->create()->assignRole('candidate');
    $this->actingAs($this->candidate);
    $this->library = route('candidate.certifications.index');
    $this->fields = ['kind' => 'ase', 'name' => 'A5', 'visibility' => 'private', 'use_for_matching' => '1',
        'issued_on' => today()->subYear()->toDateString(), 'expires_on' => today()->addMonth()->toDateString()];
    $this->proof = fn () => UploadedFile::fake()->createWithContent('private-card.pdf', "%PDF-1.4\nPrivate number\n%%EOF");
    $this->post($this->library, ['file' => ($this->proof)()] + $this->fields)->assertSessionHasNoErrors();
    $this->item = CandidateCertification::sole();
    $this->edit = route('candidate.certifications.update', $this->item);
    $this->submit = route('candidate.certifications.reviews.store', $this->item);
    $this->consent = ['revision' => 1, 'consent' => '1', 'consent_version' => CertificationReview::CONSENT_VERSION];
});

test('saving proof is private and only explicit current consent submits that saved document', function () {
    $this->get($this->library)->assertSee('Request review')->assertSee(CertificationReview::CONSENT);
    $this->post($this->submit, ['revision' => 1])->assertSessionHasErrors(['consent', 'consent_version']);
    $this->post($this->submit, ['consent' => '0'] + $this->consent)->assertSessionHasErrors('consent');
    $this->post($this->submit, ['consent_version' => 0] + $this->consent)->assertSessionHasErrors('consent_version');
    $this->post($this->submit, ['revision' => 2] + $this->consent)->assertSessionHasErrors('revision');
    $this->post($this->submit, ['file' => ($this->proof)()] + $this->consent)->assertSessionHasErrors('file');
    $this->assertDatabaseCount('certification_reviews', 0);

    $this->post($this->submit, ['status' => 'approved', 'visibility' => 'profile'] + $this->consent)
        ->assertRedirect($this->library)->assertSessionHas('notice', 'Document review requested.');
    $review = CertificationReview::sole();
    expect($review->hasCurrentConsent())->toBeTrue()
        ->and($review->certification->is($this->item))->toBeTrue()
        ->and($review->status)->toBe('pending')
        ->and($review->submitted_revision)->toBe(1)
        ->and($review->consented_at->eq(now()))->toBeTrue()
        ->and($review->consent_version)->toBe(CertificationReview::CONSENT_VERSION)
        ->and($review->evidence_digest)->toBe(CertificationReview::evidenceDigest($this->item))
        ->and($this->item->refresh()->visibility)->toBe('private')
        ->and($this->item->shared_label)->toBeNull()
        ->and($this->item->use_for_matching)->toBeTrue()
        ->and(Storage::disk('local')->allFiles())->toBe([$this->item->path])
        ->and(Storage::disk('public')->allFiles())->toBeEmpty();
    $this->get($this->library)->assertSee('Pending review')->assertSee('Withdraw request')->assertDontSee('Request review')
        ->assertDontSee($this->item->path)->assertDontSee($review->evidence_digest);
    $this->post($this->submit, $this->consent)->assertSessionHasErrors('revision');
    $this->post($this->submit, ['revision' => $this->item->revision] + $this->consent)->assertSessionHasErrors('review');
    $this->assertDatabaseCount('certification_reviews', 1);
});

test('review requires the verified owner and never grants other users access to the document or status', function () {
    $other = User::factory()->create()->assignRole('candidate');
    $this->actingAs($other)->post($this->submit, $this->consent)->assertNotFound();
    $this->actingAs(User::factory()->unverified()->create()->assignRole('candidate'))->post($this->submit, $this->consent)->assertRedirect();
    $this->assertDatabaseCount('certification_reviews', 0);
    $this->actingAs($this->candidate)->post($this->submit, $this->consent)->assertSessionHasNoErrors();
    $withdraw = $this->submit.'/'.CertificationReview::sole()->id;
    $this->actingAs($other)->delete($withdraw)->assertNotFound();
    $this->actingAs(User::factory()->create()->assignRole('employer'))->post($this->submit, $this->consent)->assertForbidden();
    $this->delete($withdraw)->assertForbidden();
    $this->get(route('candidate.certifications.file', $this->item).'?preview=1')->assertForbidden();
    $profile = CandidateProfile::forceCreate(['user_id' => $this->candidate->id, 'handle' => 'test-tech',
        'display_name' => 'Test Tech', 'visibility' => 'public', 'discoverable' => true]);
    $this->actingAs($this->candidate)->put($this->edit, ['revision' => 2, 'visibility' => 'profile', 'use_for_matching' => 0] + $this->fields)
        ->assertSessionHasNoErrors();
    expect(CertificationReview::sole()->status)->toBe('pending')
        ->and(CertificationReview::sole()->evidence_digest)->toBe(CertificationReview::evidenceDigest($this->item->refresh()));
    auth()->logout();
    $this->get($profile->url())->assertOk()->assertSee('ASE A5')->assertDontSee('Pending review')
        ->assertDontSee('private-card.pdf')->assertDontSee($this->fields['expires_on'])->assertDontSee($this->submit);
});

test('withdrawal revokes just the selected request and another submission requires fresh consent', function () {
    $this->post($this->submit, $this->consent)->assertSessionHasNoErrors();
    $review = CertificationReview::sole();
    $withdraw = $this->submit.'/'.$review->id;
    $this->post($this->library, ['name' => 'L1'] + $this->fields)->assertSessionHasNoErrors();
    $other = CandidateCertification::whereKeyNot($this->item)->sole();
    $this->delete(route('candidate.certifications.reviews.destroy', [$other, $review]))->assertNotFound();
    $this->delete($withdraw)->assertRedirect($this->library)->assertSessionHas('notice');
    $this->get($this->library)->assertSee('Request withdrawn')->assertSee('Request review');
    Storage::disk('local')->assertExists($this->item->path);
    $this->post($this->submit, $this->consent)->assertSessionHasErrors('revision');
    $this->post($this->submit, ['revision' => 3])->assertSessionHasErrors('consent');
    $this->post($this->submit, ['revision' => 3] + $this->consent)->assertSessionHasNoErrors();
    $this->delete($withdraw)->assertNotFound();
    expect($review->hasCurrentConsent())->toBeFalse()
        ->and($review->refresh()->status)->toBe('withdrawn')
        ->and($this->item->refresh()->latestReview->status)->toBe('pending');
    $this->assertDatabaseCount('certification_reviews', 2);
    $this->delete($this->edit, ['revision' => 4])->assertSessionHasNoErrors();
    $this->assertDatabaseCount('certification_reviews', 0);
    Storage::disk('local')->assertMissing($this->item->path);
});

test('changing the supporting evidence closes the request without transferring consent', function (string $change) {
    $this->post($this->submit, $this->consent)->assertSessionHasNoErrors();
    $fields = match ($change) {
        'code' => ['name' => 'L1'],
        'kind' => ['kind' => 'manufacturer'],
        'issued' => ['issued_on' => today()->subMonths(6)->toDateString()],
        'expires' => ['expires_on' => today()->addYear()->toDateString()],
        'remove' => ['remove_file' => '1'],
        'replace' => ['file' => ($this->proof)()],
    };
    $this->put($this->edit, ['revision' => 2] + $fields + $this->fields)->assertSessionHasNoErrors();
    $review = CertificationReview::sole();
    expect($review->hasCurrentConsent())->toBeFalse()
        ->and($review->status)->toBe('superseded')
        ->and($review->evidence_digest)->not->toBe(CertificationReview::evidenceDigest($this->item->refresh()));
    $this->get($this->library)->assertSee('Request closed')->assertDontSee('Pending review');
    $this->post($this->submit, $this->consent)->assertSessionHasErrors('revision');
    $this->assertDatabaseCount('certification_reviews', 1);
})->with(['code', 'kind', 'issued', 'expires', 'remove', 'replace']);

test('expired or non-ASE entries and missing or damaged evidence cannot enter review', function () {
    $this->item->forceFill(['kind' => 'manufacturer'])->save();
    $this->get($this->library)->assertDontSee('Request review');
    $this->post($this->submit, $this->consent)->assertSessionHasErrors('review');
    $this->item->forceFill(['kind' => 'ase', 'expires_on' => today()->subDay()])->save();
    $this->post($this->submit, $this->consent)->assertSessionHasErrors('review');
    $this->item->forceFill(['expires_on' => today()])->save();
    Storage::disk('local')->put($this->item->path, 'damaged');
    $this->get(route('candidate.certifications.file', $this->item).'?preview=1')->assertNotFound();
    $this->post($this->submit, $this->consent)->assertSessionHasErrors('review');
    Storage::disk('local')->delete($this->item->path);
    $this->post($this->submit, $this->consent)->assertSessionHasErrors('review');
    $this->item->forceFill(['path' => null])->save();
    $this->post($this->submit, $this->consent)->assertSessionHasErrors('review');
    $this->assertDatabaseCount('certification_reviews', 0);
});

test('a different encrypted document cannot use the original consent even if its size matches', function () {
    $this->post($this->submit, $this->consent)->assertSessionHasNoErrors();
    $review = CertificationReview::sole();
    $original = ($this->proof)()->get();
    Storage::disk('local')->put($this->item->path, Crypt::encryptString(str_replace('Private', 'Changed', $original)));
    expect($review->hasCurrentConsent())->toBeFalse();
});

test('a pending request does not outlive the certification or account', function () {
    $this->item->forceFill(['expires_on' => today()])->save();
    $this->post($this->submit, $this->consent)->assertSessionHasNoErrors();
    $review = CertificationReview::sole();
    expect($review->hasCurrentConsent())->toBeTrue();
    $this->travel(1)->day();
    expect($review->hasCurrentConsent())->toBeFalse();
    $this->get($this->library)->assertSee('Certification expired')->assertDontSee('Pending review')->assertDontSee('Request review');
    $this->candidate->delete();
    $this->assertDatabaseCount('certification_reviews', 0);
    Storage::disk('local')->assertMissing($this->item->path);
});
