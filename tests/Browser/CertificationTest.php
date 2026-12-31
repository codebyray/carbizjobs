<?php

use App\Models\CandidateCertification;
use App\Models\CandidateProfile;
use App\Models\CertificationReview;
use App\Models\Employer;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;

test('a candidate manages a private certification on mobile and confirms sharing or removal', function () {
    $candidate = User::factory()->create()->assignRole('candidate');
    $this->actingAs($candidate);

    $page = visit('/certifications')->on()->mobile()->assertSee('No certifications yet');
    // Pest's test server drops multipart fields. These two submissions have no files.
    $page->script('document.querySelector("#certification-add form").removeAttribute("enctype")');
    $page
        ->fill('#certification-add input[name=name]', 'ASE a5')
        ->click('#certification-add button[type=submit]')
        ->assertSeeIn('.account-dialog[open]', 'Only you can see this certification.')
        ->click('.account-dialog footer .primary')
        ->assertSeeIn('.portal-toast', 'Certification added.')
        ->assertSeeIn('.resume-info', 'ASE A5')
        ->assertSeeIn('.resume-info', 'Only me')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('Add document')
        ->assertScript('document.activeElement.matches(".resume-item input[type=file]")')
        ->click('.resume-item .resume-form .em-row button[type=button]')
        ->click('.resume-actions button[aria-controls^=edit-certification]');
    $page->script('document.querySelector(".resume-item .resume-form").removeAttribute("enctype")');
    $page
        ->select('.resume-item select[name=visibility]', 'profile')
        ->click('.resume-item .resume-form button[type=submit]')
        ->assertSeeIn('.account-dialog[open]', 'Everyone with profile access')
        ->click('.account-dialog footer .primary')
        ->assertSeeIn('.portal-toast', 'Certification updated.')
        ->assertSeeIn('.resume-info', 'Profile audience')
        ->click('.resume-actions .danger')
        ->assertSeeIn('dialog[open]', 'ASE A5')
        ->click('.account-dialog footer [autofocus]')
        ->assertVisible('.resume-item')
        ->click('.resume-actions .danger')
        ->click('.account-dialog footer .primary')
        ->assertSee('No certifications yet')
        ->assertNoJavaScriptErrors();
    expect($candidate->certifications()->exists())->toBeFalse();
});

test('mobile candidates explicitly consent to an ASE review and can withdraw without losing proof', function () {
    $candidate = User::factory()->create()->assignRole('candidate');
    $this->actingAs($candidate);
    $path = 'certifications/'.$candidate->id.'/card.bin';
    $bytes = UploadedFile::fake()->image('card.png', 120, 120)->get();
    Storage::disk('local')->put($path, Crypt::encryptString($bytes));
    $item = CandidateCertification::forceCreate(['user_id' => $candidate->id, 'name' => 'A5', 'kind' => 'ase', 'path' => $path,
        'filename' => 'card.png', 'size' => strlen($bytes), 'mime' => 'image/png', 'expires_on' => today()->addMonth()]);

    $page = visit('/certifications')->on()->mobile()
        ->click('Request review')
        ->assertSeeIn('.cert-review dialog[open]', 'ASE A5')
        ->assertSeeIn('.cert-review dialog[open]', 'card.png')
        ->assertDisabled('.cert-review [type=submit]')
        ->check('consent')
        ->click('.cert-review footer [autofocus]')
        ->click('Request review')
        ->assertDisabled('.cert-review [type=submit]')
        ->assertScript('document.querySelector(".cert-review dialog").scrollWidth <= document.querySelector(".cert-review dialog").clientWidth');
    expect($item->reviews()->exists())->toBeFalse();

    $page->check('consent')
        ->click('Submit request')
        ->assertSeeIn('.portal-toast', 'Document review requested.')
        ->assertSeeIn('.cert-review', 'Pending review')
        ->assertDontSee('Request review')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('Withdraw request')
        ->assertSeeIn('.account-dialog[open]', 'ASE A5')
        ->click('.account-dialog[open] footer .primary')
        ->assertSeeIn('.portal-toast', 'Review request withdrawn')
        ->assertSeeIn('.cert-review', 'Request withdrawn')
        ->assertSee('Request review')
        ->assertSeeIn('.resume-info', 'card.png')
        ->assertNoJavaScriptErrors();
    expect($item->reviews()->sole()->status)->toBe('withdrawn');
    Storage::disk('local')->assertExists($path);
});

function approvedBrowserCredential(User $candidate): CertificationReview
{
    $item = $candidate->certifications()->forceCreate([
        'name' => 'A5', 'kind' => 'ase', 'shared_label' => 'ASE A5', 'visibility' => 'employers',
        'path' => 'private/card', 'filename' => 'private.png', 'size' => 123, 'mime' => 'image/png',
    ]);

    return $item->reviews()->forceCreate([
        'status' => 'approved', 'reviewed_at' => now(), 'submitted_revision' => 1,
        'consent_version' => CertificationReview::CONSENT_VERSION, 'consented_at' => now(), 'evidence_digest' => str_repeat('a', 64),
    ]);
}

test('mobile employer search distinguishes an exact reviewed code from a written claim', function () {
    $employer = User::factory()->create()->assignRole('employer');
    Employer::factory()->active()->for($employer)->create();
    $candidate = User::factory()->create()->assignRole('candidate');
    CandidateProfile::forceCreate(['user_id' => $candidate->id, 'display_name' => 'Lee Technician',
        'handle' => 'lee-tech', 'visibility' => 'employers', 'discoverable' => true, 'credentials' => 'ASE A7']);
    approvedBrowserCredential($candidate)->forceFill(['badge_visible' => true])->save();
    $this->actingAs($employer);

    visit(route('employer.search.index', absolute: false))->on()->mobile()
        ->assertSeeIn('.shortlist-entry', 'Document reviewed')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('.talent-toggle')
        ->fill('#talent-search input[name=credentials]', 'A7')
        ->check('#talent-search input[name=reviewed]')
        ->click('#talent-search > button')
        ->assertSee('No matching candidates')
        ->click('.talent-toggle')
        ->fill('#talent-search input[name=credentials]', 'A5')
        ->click('#talent-search > button')
        ->assertSeeIn('.shortlist-entry h3', 'Lee Technician')
        ->assertSeeIn('.shortlist-entry', 'ASE A5')
        ->assertNoJavaScriptErrors();
});

test('mobile candidates confirm badge sharing separately from the credential name', function () {
    $candidate = User::factory()->create()->assignRole('candidate');
    $this->actingAs($candidate);
    $review = approvedBrowserCredential($candidate);

    visit('/certifications')->on()->mobile()
        ->assertSeeIn('.cert-review', 'Badge hidden')
        ->click('Show badge')
        ->assertSeeIn('.account-dialog[open]', 'approved employers with profile access')
        ->click('.account-dialog[open] footer [autofocus]')
        ->assertSee('Show badge')
        ->click('Show badge')
        ->click('.account-dialog[open] footer .primary')
        ->assertSeeIn('.portal-toast', 'Badge enabled')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('Hide badge')
        ->click('.account-dialog[open] footer .primary')
        ->assertSeeIn('.portal-toast', 'Badge hidden')
        ->assertSee('Show badge')
        ->assertNoJavaScriptErrors();
    expect($review->refresh()->badge_visible)->toBeFalse();
});

test('candidates can review a decline, consent to an appeal and open history privately on mobile', function () {
    $candidate = User::factory()->create()->assignRole('candidate');
    $this->actingAs($candidate);
    $case = approvedBrowserCredential($candidate);
    $item = $case->certification;
    $bytes = UploadedFile::fake()->image('card.png', 100, 100)->get();
    Storage::disk('local')->put($item->path, Crypt::encryptString($bytes));
    $item->forceFill(['size' => strlen($bytes), 'expires_on' => today()->addDays(7)])->save();
    $case->forceFill(['status' => 'declined', 'feedback' => 'The issue date differs.', 'internal_note' => 'Staff note',
        'evidence_digest' => CertificationReview::evidenceDigest($item)])->save();
    $item->increment('revision');

    visit('/certifications')->on()->mobile()
        ->click('Submit renewal')
        ->assertSeeIn('dialog[open]', 'New supporting document')
        ->assertDisabled('dialog[open] [type=submit]')
        ->assertScript('document.querySelector("dialog[open]").scrollWidth <= document.querySelector("dialog[open]").clientWidth')
        ->click('dialog[open] footer [autofocus]')
        ->click('Appeal decision')
        ->assertSeeIn('dialog[open]', 'The issue date differs.')
        ->assertDisabled('dialog[open] [type=submit]')
        ->fill('appeal_reason', 'Please check the date on the second line.')
        ->check('dialog[open] input[name=consent]')
        ->click('Submit appeal')
        ->assertSeeIn('.portal-toast', 'Appeal submitted')
        ->assertSeeIn('.cert-review', 'Pending review')
        ->click('Review history')
        ->assertSeeIn('#certificate-history[open]', 'Please check the date')
        ->assertSeeIn('#certificate-history[open]', 'The issue date differs.')
        ->assertDontSee('Staff note')
        ->click('#certificate-history footer button')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertNoJavaScriptErrors();
});

test('candidates preview encrypted evidence and fill in a manufacturer credential from preferences', function () {
    $candidate = User::factory()->create()->assignRole('candidate');
    $candidate->forceFill(['recommendation_preferences' => ['manufacturer_certifications' => ['Ford Senior Master']]])->save();
    $this->actingAs($candidate);
    $path = 'certifications/'.$candidate->id.'/sample.bin';
    $bytes = UploadedFile::fake()->image('certificate.png', 120, 120)->get();
    Storage::disk('local')->put($path, Crypt::encryptString($bytes));
    CandidateCertification::forceCreate(['user_id' => $candidate->id, 'name' => 'L1', 'kind' => 'ase', 'path' => $path,
        'filename' => 'certificate.png', 'size' => strlen($bytes), 'mime' => 'image/png', 'expires_on' => today()->addWeek()]);

    visit('/certifications')
        ->assertSee('Expiring soon')
        ->click('.resume-actions [data-preview]')
        ->assertSeeIn('#certificate-preview[open]', 'certificate.png')
        ->assertVisible('#certificate-preview [download]')
        ->assertScript('document.querySelector(".support-viewer img")?.naturalWidth === 120')
        ->click('[aria-label="Close preview"]')
        ->click('Ford Senior Master')
        ->assertSelected('#certification-add select[name=kind]', 'manufacturer')
        ->assertValue('#certification-add input[name=name]', 'Ford Senior Master')
        ->assertNoJavaScriptErrors();
});
