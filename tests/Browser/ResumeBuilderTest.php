<?php

use App\Models\CandidateProfile;
use App\Models\ResumeDraft;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

test('a candidate chooses profile details, previews edits and downloads a PDF', function () {
    $owner = User::factory()->create()->assignRole('candidate');
    $this->actingAs($owner);
    CandidateProfile::forceCreate(['user_id' => $owner->id, 'handle' => 'alex-park', 'display_name' => 'Alex Park',
        'headline' => 'Body technician', 'intro' => 'Collision repair', 'visibility' => 'private', 'skills' => 'Painting, Welding']);
    $page = visit('/resumes')->click('.em-heading a[href$="/resumes/builder"]')
        ->assertSee('Full name')->press('Download PDF')->assertSee('Add your name')
        ->press('Import from profile')->assertSeeIn('dialog[open]', 'Alex Park')
        ->click('dialog[open] input[value="0"]')->click('dialog[open] input[value="2"]')
        ->press('Import selected')->assertSee('Selection copied.')
        ->assertSeeIn('.resume-paper', 'Alex Park')->assertSeeIn('.resume-paper', 'Body technician')
        ->assertDontSeeIn('.resume-paper', $owner->email)
        ->fill('textarea[x-model="content.summary"]', 'Automotive repair & diagnostics')
        ->press('Next')->press('Add role')->fill('input[x-model="row.title"]', 'Shop technician')
        ->assertSeeIn('.resume-paper', 'Shop technician')->assertDontSee('Add your name')
        ->press('Add role')->fill('.builder-entry:nth-of-type(2) input[x-model="row.title"]', 'Service advisor')
        ->click('.builder-entry:first-of-type .em-link')->assertDontSeeIn('.resume-paper', 'Shop technician')
        ->assertSeeIn('.resume-paper', 'Service advisor')
        ->select('#builder-template', 'classic')
        ->assertVisible('.resume-paper[data-template="classic"]')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth');
    $page->script(<<<'JS'
        (() => {
            const create = URL.createObjectURL.bind(URL);
            URL.createObjectURL = blob => {
                if (blob.type === 'application/pdf') {
                    blob.slice(0, 5).text().then(header => window.resumeHeader = header);
                }
                return create(blob);
            };
        })()
        JS);
    $page->press('Download PDF')->assertSee('PDF ready.')
        ->assertScript('window.resumeHeader === "%PDF-"')
        ->press('Add role')->click('.builder-toolbar .primary')->assertSee('Draft saved privately.')
        ->click('.em-heading a[href$="/resumes"]')->click('.em-heading a[href$="/resumes/builder"]')
        ->press('Experience')->fill('.builder-entry:nth-of-type(2) input[x-model="row.title"]', 'Technician apprentice')
        ->click('.builder-toolbar .primary')->assertSee('Draft saved privately.')->assertNoJavaScriptErrors();
    expect(array_column(ResumeDraft::sole()->content['experience'], 'title'))->toBe(['Service advisor', 'Technician apprentice']);
});

test('mobile candidates can save and return to a draft, preview it and delete it', function () {
    $this->actingAs(User::factory()->create()->assignRole('candidate'));
    visit('/resumes/builder')->on()->mobile()
        ->fill('input[x-model="content.name"]', 'Jamie Taylor')
        ->select('.builder-step select', '2')->fill('textarea[x-model="content.skills"]', 'Electrical diagnostics')
        ->select('.builder-step select', '3')->press('Add program')->fill('input[x-model="row.title"]', 'Automotive technology')
        ->select('.builder-step select', '4')->press('Add accomplishment')
        ->fill('textarea[x-model="row.description"]:visible', 'Reduced rework by 10%')
        ->select('#builder-template', 'compact')
        ->click('.builder-toolbar .primary')->assertSee('Draft saved privately.')
        ->click('.em-heading a[href$="/resumes"]')->click('.em-heading a[href$="/resumes/builder"]')
        ->assertValue('input[x-model="content.name"]', 'Jamie Taylor')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->press('Preview')->assertVisible('.resume-paper[data-template="compact"]')
        ->assertSeeIn('.resume-paper', 'Electrical diagnostics')->assertSeeIn('.resume-paper', 'Automotive technology')
        ->assertSeeIn('.resume-paper', 'Reduced rework by 10%')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->press('Delete draft')->click('dialog[open] footer .primary')
        ->assertSee('Resume draft deleted.')->assertNoJavaScriptErrors();
    expect(ResumeDraft::count())->toBe(0);
});

test('candidates customize a copy and send the selected layout directly to the resume library', function () {
    Storage::fake('local');
    // Pest's in-process HTTP server skips multipart parsing. Read the actual browser fields and PDF.
    Route::matched(function (RouteMatched $event) {
        $request = $event->request;
        if (! $event->route->named('candidate.resumes.publish') || $request->files->has('file')) {
            return;
        }

        $body = $request->getContent();
        $boundary = strstr($body, "\r\n", true);
        foreach (explode($boundary, $body) as $part) {
            if (! preg_match('/name="(\w+)"/', $part, $matches)) {
                continue;
            }
            [$header, $value] = explode("\r\n\r\n", $part, 2);
            $value = substr($value, 0, -2);
            if ($matches[1] === 'file') {
                expect($header)->toContain('filename="resume.pdf"')->and($value)->toStartWith('%PDF-');
                $request->files->set('file', UploadedFile::fake()->createWithContent('resume.pdf', $value));
            } else {
                $request->merge([$matches[1] => $value ?: null]);
            }
        }
    });
    $owner = User::factory()->create()->assignRole('candidate');
    $this->actingAs($owner);
    visit('/resumes/builder')
        ->fill('#version-name', 'Service advisor')
        ->fill('input[x-model="content.name"]', 'Jamie Taylor')
        ->fill('textarea[x-model="content.summary"]', 'Service writer')
        ->press('Skills')->fill('textarea[x-model="content.skills"]', 'Customer care')
        ->fill('textarea[x-model="content.certifications"]', 'ASE A5')
        ->press('Save to library')->click('.builder-library[open] footer .primary')
        ->assertSee('Default PDF')->assertSee('PDF in library')
        ->press('Duplicate')->assertValue('#version-name', 'Copy of Service advisor')
        ->fill('#version-name', 'Shop lead')->click('.builder-toolbar .builder-layout-button')
        ->click('[data-section="summary"] input')
        ->click('[aria-label="Move Certifications up"]')
        ->press('Done')
        ->assertDontSeeIn('.resume-paper', 'Service writer')
        ->assertSeeIn('.resume-paper section:first-of-type', 'ASE A5')
        ->press('Save to library')->click('.builder-library[open] input')
        ->click('.builder-library[open] footer .primary')
        ->assertSeeIn('.version-row:first-of-type', 'Default PDF')
        ->assertSeeIn('.version-row:first-of-type', 'Shop lead')
        ->click('.version-row:first-of-type a[href*="/resumes/builder?version="]')
        ->assertSeeIn('.resume-paper section:first-of-type', 'ASE A5')
        ->assertDontSeeIn('.resume-paper', 'Service writer')
        ->press('Skills')->fill('textarea[x-model="content.skills"]', 'Team leadership')
        ->press('Update library PDF')->assertSeeIn('dialog[open]', 'general applications')
        ->press('Replace PDF')->assertSee('PDF in library')->assertNoJavaScriptErrors();
    expect($owner->resumes()->count())->toBe(2)
        ->and($owner->resumes()->where('is_default', true)->sole()->label)->toBe('Shop lead')
        ->and($owner->resumeDrafts()->oldest('id')->first()->content['hidden'])->toBe([])
        ->and($owner->resumeDrafts()->latest('id')->first()->content['hidden'])->toBe(['summary']);
});

test('mobile candidates can manage section visibility and start a separate blank version', function () {
    $this->actingAs(User::factory()->create()->assignRole('candidate'));
    visit('/resumes/builder')->on()->mobile()
        ->fill('input[x-model="content.name"]', 'Jamie Taylor')
        ->fill('textarea[x-model="content.summary"]', 'Shop lead')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('.builder-toolbar .builder-layout-button')->click('[data-section="summary"] input')
        ->press('Done')->press('Preview')->assertDontSeeIn('.resume-paper', 'Shop lead')
        ->click('.builder-toolbar .primary')->assertSee('Draft saved privately.')
        ->click('.em-heading a[href$="/resumes"]')->click('.version-list header a')
        ->assertValue('input[x-model="content.name"]', '')->fill('#version-name', 'Technician')
        ->click('.builder-toolbar .primary')->assertSee('Draft saved privately.')
        ->click('.em-heading a[href$="/resumes"]')->assertSee('Technician')->assertSee('My resume')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertNoJavaScriptErrors();
    expect(ResumeDraft::count())->toBe(2);
});
