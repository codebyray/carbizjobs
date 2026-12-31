<?php

use App\Models\CandidateCertification;
use App\Models\CertificationReview;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;

test('mobile reviewers preview private proof, confirm a request for information and see its history', function () {
    $candidate = User::factory()->create()->assignRole('candidate');
    $admin = User::factory()->create()->assignRole('admin');
    $path = 'certifications/'.$candidate->id.'/test.bin';
    $bytes = UploadedFile::fake()->image('card.png', 160, 200)->get();
    Storage::disk('local')->put($path, Crypt::encryptString($bytes));
    $item = CandidateCertification::forceCreate(['user_id' => $candidate->id, 'name' => 'A5', 'kind' => 'ase',
        'path' => $path, 'filename' => 'private.png', 'size' => strlen($bytes), 'mime' => 'image/png']);
    $this->actingAs($candidate)->post(route('candidate.certifications.reviews.store', $item), [
        'revision' => 1, 'consent' => 1, 'consent_version' => CertificationReview::CONSENT_VERSION,
    ])->assertSessionHasNoErrors();
    $this->actingAs($admin);

    $page = visit(route('admin.certification-reviews.index', absolute: false))->on()->mobile()
        ->assertSee('Awaiting review')->assertDontSee('ASE A5')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('.pm-review-row .primary')
        ->assertSeeIn('#credential-dialog[open]', 'ASE A5')
        ->assertScript('document.querySelector("#credential-dialog img")?.naturalWidth === 160')
        ->assertScript('document.querySelector("#credential-dialog").scrollWidth <= document.querySelector("#credential-dialog").clientWidth')
        ->fill('feedback', 'Please attach a clearer scan.')
        ->fill('internal_note', 'Unreadable date')
        ->click('Request info')
        ->assertSeeIn('#admin-confirm-subject', 'fresh consent')
        ->click('.account-dialog[aria-labelledby=admin-confirm-title] footer [autofocus]');
    expect(CertificationReview::sole()->status)->toBe('pending');

    $page->click('Request info')
        ->click('.account-dialog[aria-labelledby=admin-confirm-title] footer .primary')
        ->assertSeeIn('.portal-toast', 'More information requested')
        ->assertSee('No requests in this view')
        ->click('.em-tabs a[href*="needs_info"]')
        ->click('.pm-review-row button')
        ->assertSeeIn('#credential-dialog[open]', 'Unreadable date')
        ->assertSeeIn('#credential-dialog[open]', 'Please attach a clearer scan.')
        ->assertScript('!document.querySelector("#credential-dialog img")')
        ->assertNoJavaScriptErrors();
});
