<?php

use App\Models\CandidateCertification;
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
        ->click('.resume-item button[aria-controls^=edit-certification]');
    $page->script('document.querySelector(".resume-item .resume-form").removeAttribute("enctype")');
    $page
        ->select('.resume-item select[name=visibility]', 'profile')
        ->click('.resume-item button[type=submit]')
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
