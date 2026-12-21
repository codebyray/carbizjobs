<?php

use App\Models\CandidateResume;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    Storage::fake('public');
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->candidate = User::factory()->create()->assignRole('candidate');
    $this->library = route('candidate.resumes.index');
    $this->pdf = "%PDF-1.4\nPrivate resume content\n%%EOF";
    $this->upload = fn ($label = 'Service advisor', $default = false) => $this->actingAs($this->candidate)
        ->post($this->library, ['label' => $label, 'file' => UploadedFile::fake()->createWithContent('Advisor.pdf', $this->pdf), 'default' => (int) $default]);
    $this->docx = function (string $xml, bool $macro = false) {
        $temp = tmpfile();
        $path = stream_get_meta_data($temp)['uri'];
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<Types><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>');
        $zip->addFromString('word/document.xml', $xml);
        if ($macro) {
            $zip->addFromString('word/vbaProject.bin', 'unsupported');
        }
        $zip->close();

        return UploadedFile::fake()->createWithContent('My resume.docx', file_get_contents($path));
    };
});

test('the candidate library encrypts originals, labels and filenames and serves only private responses', function () {
    $this->actingAs($this->candidate)->get($this->library)->assertOk()->assertSee('No resumes yet');
    ($this->upload)()->assertSessionHasNoErrors()->assertRedirect($this->library)->assertSessionHas('notice');
    $resume = CandidateResume::sole();
    $url = route('candidate.resumes.file', $resume);
    expect($resume->is_default)->toBeTrue()
        ->and($resume->user_id)->toBe($this->candidate->id)
        ->and($resume->getRawOriginal('filename'))->not->toContain('Advisor.pdf')
        ->and($resume->getRawOriginal('label'))->not->toContain('Service advisor')
        ->and(Storage::disk('local')->get($resume->path))->not->toContain('Private resume content')
        ->and(Storage::disk('public')->allFiles())->toBeEmpty();
    $this->get($this->library)->assertOk()->assertSee('Service advisor')->assertSee('Advisor.pdf')
        ->assertSee('id="resume-preview"', false)->assertSee('data-confirm', false)->assertDontSee($resume->path);
    $download = $this->get($url)->assertOk()->assertDownload('Advisor.pdf')->assertContent($this->pdf)
        ->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    expect($download->headers->get('Cache-Control'))->toContain('no-store');
    $this->get($url.'?preview=1')->assertOk()->assertContent($this->pdf)->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('Referrer-Policy', 'no-referrer');
    Storage::disk('local')->delete($resume->path);
    $this->get($url)->assertNotFound();
});

test('Word documents preview as local text and download unchanged', function () {
    $file = ($this->docx)('<w:document xmlns:w="urn:word"><w:body><w:p><w:r><w:t>Service advisor &amp; manager</w:t></w:r></w:p></w:body></w:document>');
    $bytes = $file->get();
    $this->actingAs($this->candidate)->post($this->library, ['label' => 'Management', 'file' => $file])->assertSessionHasNoErrors();
    $resume = CandidateResume::sole();
    $url = route('candidate.resumes.file', $resume);
    expect($resume->getRawOriginal('preview_text'))->not->toContain('Service advisor');
    $this->get($url.'?preview=1')->assertOk()->assertHeader('Content-Type', 'text/plain; charset=UTF-8')->assertContent('Service advisor & manager');
    $this->get($url)->assertDownload('My resume.docx')->assertContent($bytes);
});

test('default selection survives rename and replacement and moves to the newest remaining file on removal', function () {
    ($this->upload)();
    $first = CandidateResume::sole();
    ($this->upload)('Sales', true);
    $second = CandidateResume::latest('id')->first();
    expect($first->refresh()->is_default)->toBeNull()->and($second->is_default)->toBeTrue();
    ($this->upload)('Parts');
    $third = CandidateResume::latest('id')->first();
    $this->patch(route('candidate.resumes.default', $first))->assertRedirect($this->library);
    $this->patch(route('candidate.resumes.default', $first))->assertSessionHasNoErrors();
    $update = route('candidate.resumes.update', $first);
    $this->put($update, ['label' => 'Updated'])->assertSessionHasNoErrors();
    $path = $first->path;
    expect($first->refresh()->label)->toBe('Updated')->and($first->path)->toBe($path);
    $this->post($update, ['_method' => 'PUT', 'label' => 'New file', 'file' => UploadedFile::fake()->createWithContent('New.pdf', $this->pdf)])
        ->assertSessionHasNoErrors();
    Storage::disk('local')->assertMissing($path);
    expect($first->refresh()->is_default)->toBeTrue()->and($first->filename)->toBe('New.pdf');
    $this->delete(route('candidate.resumes.destroy', $first))->assertRedirect($this->library);
    Storage::disk('local')->assertMissing($first->path);
    expect(CandidateResume::where('is_default', true)->sole()->id)->toBe($third->id);
    $this->delete(route('candidate.resumes.destroy', $second));
    $this->delete(route('candidate.resumes.destroy', $third));
    expect(CandidateResume::count())->toBe(0)->and(Storage::disk('local')->allFiles())->toBeEmpty();
});

test('guests, other candidates, unverified users, employers and staff cannot access a resume', function () {
    $this->get($this->library)->assertRedirect(route('login'));
    ($this->upload)();
    $resume = CandidateResume::sole();
    $file = route('candidate.resumes.file', $resume);
    $this->actingAs(User::factory()->unverified()->create()->assignRole('candidate'))->get($file)->assertRedirect(route('verification.notice'));
    foreach (['employer', 'admin'] as $role) {
        $this->actingAs(User::factory()->create()->assignRole($role))->get($this->library)->assertForbidden();
        $this->get($file)->assertForbidden();
        $this->post($this->library)->assertForbidden();
    }
    $this->actingAs(User::factory()->create()->assignRole('candidate'))->get($this->library)->assertDontSee($resume->filename);
    $this->get($file)->assertNotFound();
    $this->get($file.'?preview=1')->assertNotFound();
    $this->put(route('candidate.resumes.update', $resume), ['label' => 'Other'])->assertNotFound();
    $this->patch(route('candidate.resumes.default', $resume))->assertNotFound();
    $this->delete(route('candidate.resumes.destroy', $resume))->assertNotFound();
    expect($resume->refresh()->label)->toBe('Service advisor');
});

test('invalid formats, excessive files and invalid replacements leave existing files intact', function () {
    ($this->upload)();
    $resume = CandidateResume::sole();
    foreach ([
        UploadedFile::fake()->createWithContent('fake.pdf', 'invalid'),
        UploadedFile::fake()->createWithContent('fake.docx', $this->pdf),
        UploadedFile::fake()->createWithContent('file.txt', $this->pdf),
        UploadedFile::fake()->create('large.pdf', CandidateResume::MAX_MB * 1024 + 1, 'application/pdf'),
        ($this->docx)('<not-a-document/>'),
        ($this->docx)('<document><p>Text</p></document>', true),
    ] as $invalid) {
        $this->post(route('candidate.resumes.update', $resume), ['_method' => 'PUT', 'file' => $invalid, 'label' => 'Other'])->assertSessionHasErrors('file');
    }
    expect(CandidateResume::sole()->path)->toBe($resume->path);
    for ($i = 1; $i < CandidateResume::LIMIT; $i++) {
        ($this->upload)('Version '.$i)->assertSessionHasNoErrors();
    }
    ($this->upload)('Extra', true)->assertSessionHasErrors('file');
    expect(CandidateResume::count())->toBe(CandidateResume::LIMIT)
        ->and(Storage::disk('local')->allFiles())->toHaveCount(CandidateResume::LIMIT)
        ->and($resume->refresh()->is_default)->toBeTrue();
});

test('deleting a candidate account removes only its own private documents', function () {
    ($this->upload)();
    ($this->upload)('Second');
    $owner = $this->candidate;
    $this->candidate = User::factory()->create()->assignRole('candidate');
    ($this->upload)('Another candidate');
    $owner->delete();
    expect(CandidateResume::sole()->user_id)->toBe($this->candidate->id)
        ->and(Storage::disk('local')->allFiles())->toBe([CandidateResume::sole()->path]);
});
