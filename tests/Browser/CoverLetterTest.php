<?php

use App\Enums\LinkType;
use App\Models\ApplicationSubmission;
use App\Models\CoverLetter;
use App\Models\Employer;
use App\Models\JobListing;
use App\Models\User;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->user = User::factory()->create(['name' => 'Alex Park'])->assignRole('candidate');
    $this->actingAs($this->user);
    $this->job = JobListing::factory()->published()->remote()->for(Employer::factory()->active()->for(
        User::factory()->create()->assignRole('employer')
    ))->create(['title' => 'Shop technician', 'link_type' => LinkType::OnSite]);
});

test('a candidate can tailor a template, save the draft and export a real PDF', function () {
    $page = visit('/cover-letters/create?job=direct-'.$this->job->id)
        ->assertSeeIn('.resume-paper', 'Shop technician')->assertSeeIn('.paper-name', 'Alex Park')
        ->fill('#letter-label', 'Technician application')
        ->fill('textarea[x-model="content.opening"]', 'My own introduction.')
        ->select('#letter-template', 'technician')->press('Fill empty opening and closing')
        ->assertSeeIn('.resume-paper', 'My own introduction.')->assertSeeIn('.resume-paper', 'quality checks')
        ->fill('textarea[x-model="content.body"]', 'I diagnosed an intermittent misfire using a scan tool.')
        ->assertSeeIn('.resume-paper', 'intermittent misfire')
        ->click('.em-heading button.primary')->assertSeeIn('[role=status].message', 'Draft saved privately.')
        ->assertSee('Open Quick Apply')->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertNoJavaScriptErrors();
    $page->script(<<<'JS'
        (() => {
            const create = URL.createObjectURL.bind(URL);
            URL.createObjectURL = blob => {
                if (blob.type === 'application/pdf') {
                    blob.slice(0, 5).text().then(header => window.letterHeader = header);
                }
                return create(blob);
            };
        })()
        JS);
    $page->press('Download PDF')->assertSee('PDF ready.')->assertScript('window.letterHeader === "%PDF-"')
        ->click('.letter-builder > a[href$="/cover-letters"]')->assertSee('Technician application')->click('Edit letter')
        ->assertSeeIn('.resume-paper', 'intermittent misfire')
        ->assertScript('document.querySelector("#letter-template").value === "technician"')
        ->assertNoJavaScriptErrors();
});

test('mobile editors append a saved paragraph without replacing existing work', function () {
    $letter = $this->user->coverLetters()->forceCreate(['label' => 'Prior letter', 'revision' => (string) Str::uuid(),
        'content' => ['name' => 'Alex', 'body' => "Other employer.\n\nRebuilt an engine."]]);
    visit('/cover-letters')->on()->mobile()->click('New cover letter')
        ->fill('textarea[x-model="content.body"]', 'New introduction.')->press('Reuse a paragraph')
        ->assertScript('document.querySelector(".letter-picker select").options[1]?.text === "Prior letter"')->select('.letter-picker select:first-of-type[x-model="selectedId"]', (string) $letter->id)
        ->assertSeeIn('.letter-excerpt', 'Rebuilt an engine.')
        ->select('.letter-picker select[x-model="paragraph"]', '1')
        ->assertDontSeeIn('.letter-excerpt', 'Other employer.')->press('Append to section')
        ->press('Preview')->assertSeeIn('.resume-paper', 'New introduction.')->assertSeeIn('.resume-paper', 'Rebuilt an engine.')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('.em-heading button.primary')->assertSeeIn('[role=status].message', 'Draft saved privately.')->assertNoJavaScriptErrors();
    expect(CoverLetter::count())->toBe(2)->and($letter->fresh()->content['body'])->toBe("Other employer.\n\nRebuilt an engine.");
});

test('Quick Apply explicitly copies and reviews a letter while leaving the private original unchanged', function () {
    $letter = $this->user->coverLetters()->forceCreate(['label' => 'My private label', 'revision' => (string) Str::uuid(),
        'target' => 'direct-99999', 'content' => ['name' => 'Alex', 'body' => 'My saved paragraph.', 'email' => 'private@example.test']]);
    visit('/submitted-applications/apply/'.$this->job->id)->on()->mobile()
        ->fill('textarea[name=experience]', 'Shop technician')->fill('textarea[name=cover_letter]', 'Earlier text')
        ->press('Choose saved letter')->assertScript('document.querySelector(".letter-picker select").options[1]?.text === "My private label"')
        ->select('.letter-picker select', (string) $letter->id)
        ->assertSee('another job')->assertSee('My saved paragraph.')->press('Replace letter text')
        ->assertScript('document.querySelector("[name=cover_letter]").value.includes("My saved paragraph.")')
        ->fill('textarea[name=cover_letter]', 'My saved paragraph. Extra detail.')
        ->press('Review application')->assertSee('Extra detail.')->assertDontSee('Earlier text')
        ->check('input[name=consent]')->press('Submit application')->assertSee('Extra detail.')->assertNoJavaScriptErrors();
    expect(ApplicationSubmission::sole()->applicant['cover_letter'])->toBe('My saved paragraph. Extra detail.')
        ->and($letter->fresh()->content['body'])->toBe('My saved paragraph.');
});
