<?php

use App\Enums\LinkType;
use App\Models\ApplicationSubmission;
use App\Models\CandidateProfile;
use App\Models\ContactRequest;
use App\Models\Employer;
use App\Models\Interview;
use App\Models\JobListing;
use App\Models\JobOffer;
use App\Models\User;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    $this->freezeSecond();
    Notification::fake();
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->candidate = User::factory()->create()->assignRole('candidate');
    $this->company = Employer::factory()->active()->for($this->owner)->create(['name' => 'Summit Motors']);
    $this->job = JobListing::factory()->published()->remote()->for($this->company)->create([
        'title' => 'Service lead', 'link_type' => LinkType::OnSite, 'apply_url' => null,
    ]);
    $this->entry = ApplicationSubmission::forceCreate([
        'job_listing_id' => $this->job->id, 'user_id' => $this->candidate->id, 'owner_id' => $this->owner->id,
        'company_name' => $this->company->name, 'job_title' => $this->job->title,
        'applicant' => ['name' => 'Casey Candidate', 'email' => $this->candidate->email],
        'rejected_at' => now(),
    ]);
    $this->meeting = fn (array $extra = []) => Interview::forceCreate($extra + [
        'application_submission_id' => $this->entry->id, 'job_listing_id' => $this->job->id,
        'starts_at' => now()->subHours(2), 'active_until' => now()->subHour(), 'duration' => 60,
        'timezone' => 'America/Denver', 'format' => 'video', 'location' => 'https://meet.example.com/private',
        'slots' => [], 'status' => 'confirmed', 'attendance' => 'completed', 'preparation' => 'Private hiring notes',
    ]);
    $this->index = route('candidate.hiring-feedback.index');
    $this->form = route('candidate.hiring-feedback.show', $this->job);
    $this->application = route('candidate.submissions.show', $this->entry);
    $this->ratings = ['overall' => 4, 'communication' => 3, 'professionalism' => 5, 'accuracy' => 'unknown',
        'improvements' => ['pay', 'updates'], 'consent' => '1'];
});

test('a verified candidate can rate a final decision once and answers cannot be joined to receipts by ID', function () {
    $this->actingAs($this->candidate)->get($this->application)->assertOk()->assertSee($this->form);
    $this->get($this->index)->assertOk()->assertSee($this->form);
    $this->get($this->form)->assertOk()->assertSee('Verified interaction')->assertDontSee('Interview experience');
    $this->post($this->form, $this->ratings + ['user_id' => $this->owner->id, 'employer_id' => 99999, 'comment' => 'My real name'])
        ->assertSessionHasNoErrors()->assertRedirect(route('candidate.hiring-feedback.index', ['sent' => 1]));
    $this->post($this->form, ['overall' => 1] + $this->ratings)->assertSessionHas('notice');
    $this->get($this->form)->assertRedirect();
    $this->get($this->index)->assertDontSee('Rate experience');
    $this->get($this->application)->assertOk()->assertSee('Feedback submitted')->assertDontSee('More frequent updates');
    $this->get($this->index.'?sent=1')->assertOk()->assertSee('Service lead')->assertDontSee('More frequent updates');
    $answer = (array) DB::table('hiring_feedback')->sole();
    expect(array_keys($answer))->toBe(['id', 'employer_id', 'month', 'overall', 'communication', 'professionalism', 'accuracy', 'interview', 'improvements', 'consent_version'])
        ->and($answer['employer_id'])->toBe($this->company->id)
        ->and($answer['month'])->toBe(now('UTC')->startOfMonth()->toDateString())
        ->and($answer['overall'])->toBe(4)->and($answer['accuracy'])->toBeNull()->and($answer['interview'])->toBeNull()
        ->and(json_decode($answer['improvements'], true))->toBe(['pay', 'updates'])
        ->and((array) DB::table('hiring_feedback_receipts')->sole())->toBe(['user_id' => $this->candidate->id, 'job_listing_id' => $this->job->id]);
    Notification::assertNothingSent();
    $this->actingAs($this->owner)->get(route('employer.applicants.index'))->assertOk()
        ->assertDontSee('Feedback submitted')->assertDontSee('More frequent updates');
});

test('access requires a verified candidate with permission and their own eligible interaction', function () {
    $this->get($this->index)->assertRedirect(route('login'));
    $this->actingAs($this->owner)->get($this->index)->assertForbidden();
    $this->post($this->form, $this->ratings)->assertForbidden();
    $this->actingAs(User::factory()->unverified()->create()->assignRole('candidate'))->get($this->index)->assertRedirect();
    $this->actingAs(User::factory()->create()->assignRole('candidate'))->get($this->form)->assertNotFound();
    $this->post($this->form, $this->ratings)->assertNotFound();
    $this->candidate->roles()->first()->revokePermissionTo('applications.own.update');
    $this->actingAs($this->candidate->fresh())->post($this->form, $this->ratings)->assertForbidden();
    $this->assertDatabaseCount('hiring_feedback', 0);
});

test('invalid ratings, forged interview scores and missing consent never consume participation', function () {
    $this->actingAs($this->candidate)->post($this->form, [
        'overall' => 6, 'communication' => -1, 'professionalism' => 'fine', 'interview' => 5, 'accuracy' => 0,
        'improvements' => ['not-allowed', 'pay', 'pay', 'timing'],
    ])->assertSessionHasErrors(['overall', 'communication', 'professionalism', 'interview', 'accuracy', 'improvements', 'improvements.0', 'consent']);
    $this->assertDatabaseCount('hiring_feedback_receipts', 0);
    $this->assertDatabaseCount('hiring_feedback', 0);
});

test('only completed interviews qualify and multiple rounds plus a final decision still earn one response', function () {
    $this->entry->forceFill(['rejected_at' => null, 'invitation' => 'video', 'invited_at' => now()->subDays(2),
        'interview_reply' => 'interested', 'replied_at' => now()->subDay()])->save();
    $this->actingAs($this->candidate)->get($this->form)->assertNotFound();
    $meeting = ($this->meeting)(['attendance' => 'no_show']);
    $this->get($this->form)->assertNotFound();
    $meeting->forceFill(['attendance' => 'completed', 'status' => 'cancelled'])->save();
    $this->get($this->form)->assertNotFound();
    $meeting->forceFill(['status' => 'confirmed'])->save();
    $this->get(route('interviews.show', $meeting))->assertOk()->assertSee($this->form)->assertDontSee('Private hiring notes');
    $this->get($this->form)->assertOk()->assertSee('Interview experience')->assertDontSee('Private hiring notes');
    $this->post($this->form, $this->ratings)->assertSessionHasErrors('interview');
    ($this->meeting)(['round_number' => 2]);
    $this->entry->forceFill(['rejected_at' => now()])->save();
    $this->get($this->index)->assertViewHas('jobs', fn ($jobs) => $jobs->total() === 1);
    $this->post($this->form, $this->ratings + ['interview' => 2])->assertSessionHasNoErrors()->assertRedirect();
    expect(DB::table('hiring_feedback')->sole()->interview)->toBe(2);
});

test('a live outreach relationship qualifies by completed interview or confirmed hire and a block closes access', function () {
    $this->entry->delete();
    $profile = CandidateProfile::forceCreate(['user_id' => $this->candidate->id, 'handle' => 'casey',
        'display_name' => 'Casey', 'headline' => 'Mechanic', 'visibility' => 'employers', 'accepts_contact' => true]);
    $thread = ContactRequest::forceCreate(['candidate_profile_id' => $profile->id, 'employer_id' => $this->company->id,
        'sender_id' => $this->owner->id, 'status' => 'accepted', 'introduction' => 'Join our shop.']);
    $meeting = ($this->meeting)(['application_submission_id' => null, 'contact_request_id' => $thread->id]);
    $this->actingAs($this->candidate)->get($this->form)->assertOk()->assertSee('Interview experience');
    $meeting->forceFill(['attendance' => null])->save();
    $this->post($this->form, $this->ratings + ['interview' => 5])->assertNotFound();
    $offer = JobOffer::forceCreate(['owner_id' => $this->owner->id, 'candidate_id' => $this->candidate->id,
        'employer_id' => $this->company->id, 'job_listing_id' => $this->job->id, 'contact_request_id' => $thread->id,
        'terms' => [], 'revision' => 1, 'status' => 'accepted', 'expires_at' => now()->addWeek()]);
    $this->get($this->form)->assertNotFound();
    $offer->forceFill(['hired_at' => now()])->save();
    $this->get($this->form)->assertOk()->assertDontSee('Interview experience');
    $thread->forceFill(['status' => 'blocked'])->save();
    $this->post($this->form, $this->ratings)->assertNotFound();
    $this->assertDatabaseCount('hiring_feedback', 0);
});

test('a company team member cannot rate a job and other companies cannot inherit feedback access', function () {
    $this->actingAs($this->candidate)->get($this->form)->assertOk();
    $seat = $this->company->hiringMembers()->forceCreate([
        'owner_id' => $this->owner->id, 'user_id' => $this->candidate->id,
        'role' => 'recruiter', 'accepted_at' => now(), 'expires_at' => now()->addDay(),
    ]);
    $this->post($this->form, $this->ratings)->assertNotFound();
    $seat->delete();
    $other = Employer::factory()->active()->for($this->owner)->create(['name' => 'Another shop']);
    $this->job->forceFill(['employer_id' => $other->id])->save();
    $this->get($this->form)->assertNotFound();
    $this->assertDatabaseCount('hiring_feedback_receipts', 0);
});

test('eligibility is rechecked on submission after a withdrawal, confidentiality or ownership change', function () {
    $this->actingAs($this->candidate)->get($this->form)->assertOk();
    $this->entry->forceFill(['withdrawn_at' => now()])->save();
    $this->post($this->form, $this->ratings)->assertNotFound();
    $this->entry->forceFill(['withdrawn_at' => null, 'rejected_at' => null, 'hired_at' => now()])->save();
    $this->get($this->form)->assertOk();
    $this->job->forceFill(['is_confidential' => true])->save();
    $this->get($this->index)->assertDontSee('Summit Motors');
    $this->post($this->form, $this->ratings)->assertNotFound();
    $this->job->forceFill(['is_confidential' => false])->save();
    $this->company->forceFill(['user_id' => User::factory()->create()->assignRole('employer')->id])->save();
    $this->post($this->form, $this->ratings)->assertNotFound();
    $this->assertDatabaseCount('hiring_feedback', 0);
});
