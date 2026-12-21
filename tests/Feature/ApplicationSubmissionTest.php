<?php

use App\Enums\EmployerStatus;
use App\Enums\LinkType;
use App\Enums\ListingStatus;
use App\Models\ApplicationSubmission;
use App\Models\CandidateProfile;
use App\Models\ContactRequest;
use App\Models\Employer;
use App\Models\JobApplication;
use App\Models\JobListing;
use App\Models\User;
use App\Support\EmployerQuality;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->freezeSecond();
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->company = Employer::factory()->active()->for($this->owner)->create();
    $this->candidate = User::factory()->create()->assignRole('candidate');
    $this->job = JobListing::factory()->published()->for($this->company)->create([
        'workplace' => 'remote', 'city' => null, 'zip_code' => null, 'state_code' => null,
        'link_type' => LinkType::OnSite,
    ]);
    $this->apply = route('candidate.submissions.create', $this->job);
    $this->inbox = route('employer.listings.show', $this->job);
    $this->data = ['version' => $this->job->applicationVersion($this->candidate), 'experience' => 'I have worked on diesel engines for five years.', 'consent' => '1', 'published_at' => $this->job->published_at->timestamp];
});

test('employers can switch a draft between external destinations and on-site intake', function () {
    $this->actingAs($this->owner);
    $this->get(route('employer.listings.create'))->assertOk()->assertSee('Accept applications on Car Business Jobs');
    $fields = $this->job->only('title', 'job_category_id', 'employment_type_id', 'employer_id') + ['workplace' => 'remote'];
    $store = route('employer.listings.store');
    foreach (['apply', 'details'] as $type) {
        $this->post($store, $fields + ['link_type' => $type])->assertSessionHasErrors('apply_url');
    }
    $this->post($store, $fields + ['link_type' => 'onsite'])->assertSessionHasNoErrors();
    $draft = JobListing::where('status', ListingStatus::Draft)->sole();
    expect($draft->apply_url)->toBeNull()->and($draft->acceptsOnSite())->toBeTrue()
        ->and(EmployerQuality::listing($draft)->missing)->not->toHaveKey('apply_url');
    $edit = route('employer.listings.update', $draft);
    $this->put($edit, $fields + ['link_type' => 'details', 'apply_url' => 'https://shop.example/jobs/1'])->assertSessionHasNoErrors();
    expect($draft->refresh()->link_type)->toBe(LinkType::Details);
    $this->put($edit, $fields + ['link_type' => 'onsite', 'apply_url' => 'https://shop.example/jobs/1'])->assertSessionHasNoErrors();
    expect($draft->refresh()->apply_url)->toBeNull();
    $this->post(route('employer.listings.submit', $draft))->assertSessionHasNoErrors();
    expect($draft->refresh()->status)->toBe(ListingStatus::Pending);
});

test('on-site jobs are discoverable without an outbound destination and enforce verified candidate access', function () {
    $this->get($this->job->publicUrl())->assertOk()->assertSee('Sign in to apply')->assertSee($this->apply);
    $this->get($this->apply)->assertRedirect(route('login'));
    $this->get(route('jobs.out', ['direct', $this->job->id]))->assertNotFound();
    $this->actingAs($this->owner)->post($this->apply, $this->data)->assertForbidden();
    $this->actingAs(User::factory()->unverified()->create()->assignRole('candidate'))
        ->post($this->apply, $this->data)->assertRedirect(route('verification.notice'));
    $this->actingAs($this->candidate)->get(route('jobs.index'))->assertOk()->assertSee($this->apply);
    $this->get($this->apply)->assertOk()->assertSee('Submit application')->assertSee($this->candidate->email);
    $this->post($this->apply, ['experience' => str_repeat('a', 2001)])->assertSessionHasErrors(['experience', 'consent']);
    expect(ApplicationSubmission::count())->toBe(0)->and($this->job->clicks()->count())->toBe(0);
});

test('applications are separate from private tracking with a durable receipt and a single review and withdrawal', function () {
    $this->candidate->applications()->create(['job_listing_id' => $this->job->id, 'notes' => 'Keep salary notes private']);
    $this->actingAs($this->candidate)->post($this->apply, $this->data + ['email' => 'other@example.com', 'owner_id' => 999, 'reviewed_at' => now()])
        ->assertSessionHasNoErrors()->assertSessionHas('notice');
    $entry = ApplicationSubmission::sole();
    $receipt = route('candidate.submissions.show', $entry);
    $withdraw = route('candidate.submissions.withdraw', $entry);
    $review = route('employer.applicants.review', $entry);
    expect($entry->status())->toBe('Submitted')->and($entry->applicant['email'])->toBe($this->candidate->email)
        ->and($entry->getRawOriginal('applicant'))->not->toContain($this->candidate->email);
    $this->get($this->apply)->assertRedirect($receipt);
    $this->get($this->job->publicUrl())->assertSee('View application');
    $this->get(route('candidate.submissions.index'))->assertOk()->assertSee($receipt);
    $this->get($receipt)->assertOk()->assertSee('Withdraw application');
    $this->post($this->apply, ['experience' => 'Overwrite'] + $this->data)->assertRedirect($receipt);
    expect(ApplicationSubmission::sole()->applicant['experience'])->toBe($this->data['experience']);
    $this->actingAs($this->owner)->get(route('dashboard'))->assertOk()->assertSee('applicant');
    $this->get($this->inbox)->assertOk()->assertSee($this->candidate->email)
        ->assertSee($this->data['experience'])->assertDontSee('Keep salary notes private');
    $this->patch($review)->assertSessionHas('notice');
    $reviewed = $entry->refresh()->reviewed_at;
    $this->travel(1)->hour();
    $this->patch($review);
    expect($entry->refresh()->reviewed_at->equalTo($reviewed))->toBeTrue();
    $this->actingAs($this->candidate)->get($receipt)->assertOk()->assertSee('Reviewed by employer');
    $this->patch($withdraw)->assertRedirect($receipt);
    $withdrawn = $entry->refresh()->withdrawn_at;
    $this->travel(1)->hour();
    $this->patch($withdraw);
    expect($entry->refresh()->withdrawn_at->equalTo($withdrawn))->toBeTrue();
    $this->post($this->apply, $this->data)->assertRedirect($receipt);
    expect(ApplicationSubmission::sole()->status())->toBe('Withdrawn')
        ->and(JobApplication::sole()->notes)->toBe('Keep salary notes private');
    $this->actingAs($this->owner)->get($this->inbox)->assertOk()->assertDontSee($this->candidate->email)->assertDontSee($this->data['experience']);
    $this->patch($review)->assertNotFound();
    $this->job->delete();
    $this->actingAs($this->candidate)->get($receipt)->assertOk()->assertSee($this->job->title)
        ->assertSee('Reviewed by employer')->assertSee('Withdrawn')->assertDontSee('Withdraw application');
});

test('only the candidate and original approved listing owner have access to their respective views', function () {
    $this->job->update(['is_confidential' => true]);
    $this->data['version'] = $this->job->applicationVersion($this->candidate);
    $this->actingAs($this->candidate)->get($this->apply)->assertDontSee($this->company->name);
    $this->post($this->apply, $this->data);
    $entry = ApplicationSubmission::sole();
    $receipt = route('candidate.submissions.show', $entry);
    $review = route('employer.applicants.review', $entry);
    $this->get($receipt)->assertSee('Confidential')->assertDontSee($this->company->name);
    $this->actingAs(User::factory()->create()->assignRole('candidate'))->get($receipt)->assertNotFound();
    $this->patch(route('candidate.submissions.withdraw', $entry))->assertNotFound();
    $other = User::factory()->create()->assignRole('employer');
    $this->actingAs($other)->get($this->inbox)->assertForbidden();
    $this->patch($review)->assertNotFound();
    $this->company->forceFill(['status' => EmployerStatus::Pending])->save();
    $this->actingAs($this->owner)->get($this->inbox)->assertDontSee($this->data['experience']);
    $this->patch($review)->assertNotFound();
    $this->company->forceFill(['status' => EmployerStatus::Active, 'user_id' => $other->id])->save();
    $this->actingAs($other)->get($this->inbox)->assertOk()->assertDontSee($this->data['experience']);
    $this->patch($review)->assertNotFound();
});

test('submission rechecks a listing at send time', function (string $change) {
    $this->actingAs($this->candidate)->get($this->apply)->assertOk();
    match ($change) {
        'expired' => $this->travel(31)->days(),
        'closed' => $this->job->forceFill(['status' => ListingStatus::Archived])->save(),
        'external' => $this->job->update(['link_type' => LinkType::Apply, 'apply_url' => 'https://shop.example/careers']),
        'unapproved' => $this->company->forceFill(['status' => EmployerStatus::Pending])->save(),
        'deleted' => $this->job->delete(),
    };
    $this->post($this->apply, $this->data)->assertNotFound();
    expect(ApplicationSubmission::count())->toBe(0);
})->with(['expired', 'closed', 'external', 'unapproved', 'deleted']);

test('a stale form cannot submit against a later publication', function () {
    $this->actingAs($this->candidate)->post($this->apply, ['published_at' => 1] + $this->data)->assertSessionHasErrors('listing');
    expect(ApplicationSubmission::count())->toBe(0);
});

test('a blocked employer cannot receive an application and a private profile is never shared', function () {
    $profile = CandidateProfile::forceCreate([
        'user_id' => $this->candidate->id, 'handle' => 'private-tech',
        'display_name' => 'Private applicant name', 'intro' => 'Private profile content',
    ]);
    $contact = ContactRequest::forceCreate([
        'candidate_profile_id' => $profile->id, 'sender_id' => $this->owner->id, 'employer_id' => $this->company->id,
        'status' => 'blocked', 'introduction' => 'An earlier contact request',
    ]);
    $this->actingAs($this->candidate)->post($this->apply, $this->data)->assertForbidden();
    expect(ApplicationSubmission::count())->toBe(0);
    $contact->delete();
    $this->post($this->apply, $this->data)->assertSessionHasNoErrors();
    $this->actingAs($this->owner)->get($this->inbox)->assertOk()->assertSee($this->data['experience'])
        ->assertDontSee('Private applicant name')->assertDontSee('Private profile content');
});

test('a candidate can withdraw after a listing closes without creating a private tracker entry', function () {
    $this->actingAs($this->candidate)->post($this->apply, $this->data);
    $entry = ApplicationSubmission::sole();
    $this->job->forceFill(['status' => ListingStatus::Archived])->save();
    $this->get(route('candidate.submissions.show', $entry))->assertOk()->assertDontSee($this->job->publicUrl());
    $this->patch(route('candidate.submissions.withdraw', $entry))->assertSessionHas('notice');
    expect($entry->refresh()->status())->toBe('Withdrawn')->and(JobApplication::count())->toBe(0);
});

test('the database independently prevents duplicate submissions', function () {
    $this->actingAs($this->candidate)->post($this->apply, $this->data);
    $copy = ApplicationSubmission::sole()->getAttributes();
    unset($copy['id']);
    DB::table('application_submissions')->insert($copy);
})->throws(UniqueConstraintViolationException::class);

test('employers can add up to three distinct prompts and external listings discard them', function () {
    $this->actingAs($this->owner);
    $fields = $this->job->only('title', 'job_category_id', 'employment_type_id', 'employer_id')
        + ['workplace' => 'remote', 'link_type' => 'onsite'];
    $store = route('employer.listings.store');
    $this->post($store, $fields + ['application_questions' => ['a', 'b', 'c', 'd']])->assertSessionHasErrors('application_questions');
    $this->post($store, $fields + ['application_questions' => ['a', 'A']])->assertSessionHasErrors('application_questions.0');
    $this->post($store, $fields + ['application_questions' => [str_repeat('a', 201)]])->assertSessionHasErrors('application_questions.0');
    $this->post($store, $fields + ['application_questions' => ['Certifications?', '', 'Available start date?']])->assertSessionHasNoErrors();
    $draft = JobListing::where('status', ListingStatus::Draft)->sole();
    expect($draft->application_questions)->toBe(['Certifications?', 'Available start date?']);
    $this->get(route('employer.listings.show', $draft))->assertOk()->assertSee('Available start date?');
    $this->get(route('employer.listings.edit', $draft))->assertOk()->assertSee('Certifications?');
    $this->put(route('employer.listings.update', $draft), [
        'link_type' => 'apply', 'apply_url' => 'https://shop.example/jobs/1', 'application_questions' => ['Old prompt'],
    ] + $fields)->assertSessionHasNoErrors();
    expect($draft->refresh()->application_questions)->toBeNull();
});

test('Quick Apply saves the reviewed resume and answers independently of the library and job', function () {
    Storage::fake('local');
    $this->job->update(['application_questions' => ['Which tools have you used?', 'Availability?']]);
    $bytes = "%PDF-1.4\nOriginal skills\n%%EOF";
    $this->actingAs($this->candidate)->post(route('candidate.resumes.store'), [
        'label' => 'Private search label', 'file' => UploadedFile::fake()->createWithContent('Advisor.pdf', $bytes),
    ])->assertSessionHasNoErrors();
    $resume = $this->candidate->resumes()->sole();
    $this->get($this->job->publicUrl())->assertSee('Quick Apply');
    $this->get($this->apply)->assertSee('Review application')->assertSee('Advisor.pdf')
        ->assertSee($resume->selectionKey())->assertSee('Availability?')->assertDontSee($resume->path);
    $payload = [
        'version' => $this->job->applicationVersion($this->candidate),
        'resume' => $resume->selectionKey(), 'cover_letter' => 'Excited to join the shop!',
        'answers' => ['CDK and Dealertrack', 'Next Tuesday'], 'questions' => ['Fake prompt'], 'experience' => '',
    ] + $this->data;
    $this->post($this->apply, $payload)->assertSessionHasNoErrors();
    $entry = ApplicationSubmission::sole();
    $this->post($this->apply, $payload)->assertRedirect(route('candidate.submissions.show', $entry));
    $copy = $entry->applicant['resume']['path'];
    expect($entry->applicant['experience'])->toBeNull()
        ->and($copy)->not->toBe($resume->path)
        ->and(Storage::disk('local')->allFiles())->toHaveCount(2)
        ->and(Storage::disk('local')->get($copy))->not->toContain('Original skills')
        ->and($entry->getRawOriginal('applicant'))->not->toContain('Next Tuesday', 'Excited', 'Advisor.pdf');
    $this->delete(route('candidate.resumes.destroy', $resume))->assertSessionHasNoErrors();
    $this->job->update(['application_questions' => ['New prompt?']]);
    $candidateUrl = route('candidate.submissions.resume', $entry);
    $ownerUrl = route('employer.applicants.resume', $entry);
    $receipt = route('candidate.submissions.show', $entry);
    $this->get($receipt)->assertOk()->assertSee('Which tools have you used?')->assertSee('Next Tuesday')
        ->assertSee('Excited to join the shop!')->assertSee($candidateUrl)->assertDontSee('Fake prompt');
    $this->get($candidateUrl)->assertDownload('Advisor.pdf')->assertContent($bytes);
    $this->actingAs($this->owner)->get($this->inbox)->assertOk()->assertSee('CDK and Dealertrack')
        ->assertSee('Excited to join the shop!')->assertSee($ownerUrl)->assertDontSee('Private search label')->assertDontSee($copy);
    $this->get($ownerUrl)->assertDownload('Advisor.pdf')->assertContent($bytes);
    $preview = $this->get($ownerUrl.'?preview=1')->assertOk()->assertContent($bytes)->assertHeader('Content-Type', 'application/pdf');
    expect($preview->headers->get('Cache-Control'))->toContain('no-store');
    $this->actingAs($this->candidate)->patch(route('candidate.submissions.withdraw', $entry))->assertRedirect($receipt);
    $this->get($candidateUrl)->assertOk();
    $this->actingAs($this->owner)->get($ownerUrl)->assertNotFound();
    $this->get($ownerUrl.'?preview=1')->assertNotFound();
    $this->candidate->delete();
    Storage::disk('local')->assertMissing($copy);
});

test('applications reject changed, missing and other candidates’ resumes and restrict the submitted file', function () {
    Storage::fake('local');
    $file = fn () => UploadedFile::fake()->createWithContent('Resume.pdf', "%PDF-1.4\nText\n%%EOF");
    $this->actingAs($this->candidate)->post(route('candidate.resumes.store'), ['label' => 'A', 'file' => $file()]);
    $resume = $this->candidate->resumes()->sole();
    $old = $resume->selectionKey();
    $this->post(route('candidate.resumes.update', $resume), ['_method' => 'PUT', 'label' => 'B', 'file' => $file()]);
    $this->post($this->apply, ['resume' => $old] + $this->data)->assertSessionHasErrors('resume');
    $other = User::factory()->create()->assignRole('candidate');
    $new = $resume->refresh()->selectionKey();
    $this->actingAs($other)->post($this->apply, ['version' => $this->job->applicationVersion($other), 'resume' => $new] + $this->data)
        ->assertSessionHasErrors('resume');
    $content = Storage::disk('local')->get($resume->path);
    Storage::disk('local')->delete($resume->path);
    $this->actingAs($this->candidate)->post($this->apply, ['resume' => $new] + $this->data)->assertSessionHasErrors('resume');
    expect(ApplicationSubmission::count())->toBe(0);
    Storage::disk('local')->put($resume->path, $content);
    $this->post($this->apply, ['resume' => $new] + $this->data)->assertSessionHasNoErrors();
    $entry = ApplicationSubmission::sole();
    $url = route('employer.applicants.resume', $entry);
    $this->actingAs($other)->get(route('candidate.submissions.resume', $entry))->assertNotFound();
    $this->get($url)->assertForbidden();
    $outsider = User::factory()->create()->assignRole('employer');
    $this->actingAs($outsider)->get($url)->assertNotFound();
    $this->company->forceFill(['status' => EmployerStatus::Pending])->save();
    $this->actingAs($this->owner)->get($url)->assertNotFound();
    $this->company->forceFill(['status' => EmployerStatus::Active, 'user_id' => $outsider->id])->save();
    $this->get($url)->assertNotFound();
    $this->actingAs($outsider)->get($url)->assertNotFound();
});

test('Quick Apply requires consent, current questions, matching answers and a resume or experience', function () {
    $this->actingAs($this->candidate);
    $this->post($this->apply, ['answers' => ['extra']] + $this->data)->assertSessionHasErrors('answers');
    $this->post($this->apply, ['experience' => '', 'consent' => '0', 'cover_letter' => str_repeat('x', 4001)] + $this->data)
        ->assertSessionHasErrors(['experience', 'consent', 'cover_letter']);
    $this->job->update(['application_questions' => ['Certifications?']]);
    $this->post($this->apply, ['answers' => ['ASE']] + $this->data)->assertSessionHasErrors('listing');
    $valid = ['version' => $this->job->applicationVersion($this->candidate)] + $this->data;
    $this->post($this->apply, $valid)->assertSessionHasErrors('answers');
    $this->post($this->apply, ['answers' => ['a', 'b']] + $valid)->assertSessionHasErrors('answers');
    $this->post($this->apply, ['answers' => [' ']] + $valid)->assertSessionHasErrors('answers.0');
    $this->post($this->apply, ['answers' => [str_repeat('x', 1001)]] + $valid)->assertSessionHasErrors('answers.0');
    expect(ApplicationSubmission::count())->toBe(0);
    $this->post($this->apply, ['answers' => ['ASE']] + $valid)->assertSessionHasNoErrors();
    $entry = ApplicationSubmission::sole();
    $this->get(route('candidate.submissions.resume', $entry))->assertNotFound();
    $this->actingAs($this->owner)->get(route('employer.applicants.resume', $entry))->assertNotFound();
});
