<?php

use App\Models\CandidateProfile;
use App\Models\PortfolioProject;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->candidate = User::factory()->create()->assignRole('candidate');
    $this->profile = CandidateProfile::forceCreate(['user_id' => $this->candidate->id, 'handle' => 'kai-park',
        'display_name' => 'Kai Park', 'headline' => 'Apprentice', 'intro' => 'I work on diesel trucks.', 'visibility' => 'public']);
});

test('a candidate creates a private mobile project and explicitly shares, edits and deletes it', function () {
    $this->actingAs($this->candidate);
    $page = visit('/professional-profile')->on()->mobile()->click('a.em-btn[href$="/portfolio"]')
        ->click('Add project')->assertSee('Before and after')
        ->attach('before_photo', public_path('apple-touch-icon.png'))
        ->assertScript('document.querySelector("img[alt^=New]").naturalWidth > 0')
        ->click('Clear selection')->assertScript('document.querySelector("input[name=before_photo]").files.length === 0')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->fill('title', 'Engine rebuild')->fill('description', 'Rebuilt the top end.')->fill('tools', 'Torque wrench');
    // The in-process browser server only parses URL-encoded forms. Feature tests cover multipart uploads.
    $page->script('document.querySelector("#portfolio-editor").removeAttribute("enctype")');
    $page->press('Save private project')->assertSee('Private project created.')->assertSee('Torque wrench')
        ->assertSelected('visibility', 'private')
        ->select('visibility', 'profile')->press('Update visibility')
        ->assertSeeIn('#admin-confirm-subject', 'everyone who can view your profile')
        ->click('.account-dialog footer .primary')->assertSee('Project visibility updated.')
        ->assertSelected('visibility', 'profile')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('Preview profile')->assertSee('Engine rebuild')->click('Manage projects')
        ->click('Edit')->fill('title', 'Diesel engine rebuild');
    $page->script('document.querySelector("#portfolio-editor").removeAttribute("enctype")');
    $page->press('Save changes')->click('.account-dialog footer .primary')->assertSee('Diesel engine rebuild')
        ->press('Delete project')->click('.account-dialog footer [autofocus]')->assertSee('Diesel engine rebuild')
        ->press('Delete project')->click('.account-dialog footer .primary')->assertSee('Project deleted.')
        ->assertSee('Show your first project')->assertNoJavaScriptErrors();
    expect(PortfolioProject::count())->toBe(0);
});

test('public visitors can switch between authorized before and after photos in the viewer', function () {
    Storage::fake('local');
    $project = PortfolioProject::forceCreate(['user_id' => $this->candidate->id, 'title' => 'Restoration project',
        'details' => ['description' => 'Painted the hood.', 'result' => null, 'tools' => [], 'skills' => ['Paint'], 'completed' => null],
        'visibility' => 'profile', 'before_photo' => (string) Str::uuid(), 'after_photo' => (string) Str::uuid()]);
    foreach ($project->photoIds() as $id) {
        Storage::disk('local')->put($project->path($id), UploadedFile::fake()->image('test.jpg', 250, 200)->get());
    }
    visit('/candidates/@kai-park')->on()->mobile()->assertSee('Restoration project')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('a[aria-label^="Enlarge before"]')->assertVisible('dialog.portfolio-viewer[open]')
        ->assertScript('document.querySelector(".portfolio-viewer img").naturalWidth === 250')
        ->click('.portfolio-viewer footer button:last-child')
        ->assertScript('document.querySelector(".portfolio-viewer img").src.endsWith("'.$project->after_photo.'")')
        ->click('[aria-label="Close photo"]')->assertMissing('dialog.portfolio-viewer[open]')->assertNoJavaScriptErrors();
});
