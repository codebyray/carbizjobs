<?php

use App\Enums\LinkType;
use App\Enums\NoticeTopic;
use App\Models\ApplicationSubmission;
use App\Models\CandidateProfile;
use App\Models\Employer;
use App\Models\Finalist;
use App\Models\FinalistReview;
use App\Models\JobListing;
use App\Models\JobOffer;
use App\Models\PipelineEntry;
use App\Models\User;
use App\Notifications\PortalNotice;
use Carbon\CarbonImmutable;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-04 14:00:00', 'UTC'));
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->company = Employer::factory()->active()->for($this->owner)->create();
    $this->job = JobListing::factory()->published()->remote()->for($this->company)->create(['link_type' => LinkType::OnSite]);
    $this->candidate = User::factory()->create()->assignRole('candidate');
    $this->recruiter = User::factory()->create()->assignRole('employer');
    $this->seat = $this->company->hiringMembers()->forceCreate(['owner_id' => $this->owner->id,
        'user_id' => $this->recruiter->id, 'role' => 'recruiter', 'accepted_at' => now(), 'expires_at' => now()->addDay()]);
    $this->entry = ApplicationSubmission::forceCreate([
        'job_listing_id' => $this->job->id, 'owner_id' => $this->owner->id, 'user_id' => $this->candidate->id,
        'job_title' => $this->job->title, 'company_name' => $this->company->name, 'share_with_recruiter' => true,
        'applicant' => ['name' => 'Alex Applicant', 'email' => $this->candidate->email, 'experience' => 'Diesel engines'],
    ]);
    $this->card = PipelineEntry::forceCreate(['user_id' => $this->owner->id, 'employer_id' => $this->company->id,
        'application_submission_id' => $this->entry->id, 'job_listing_id' => $this->job->id,
        'assigned_to' => $this->recruiter->id, 'stage' => 'shortlisted']);
    $this->index = route('employer.finalists.index');
    $this->store = route('employer.finalists.store', ['application', $this->entry]);
    $this->actingAs($this->owner);
    $this->post($this->store)->assertRedirect()->assertSessionHasNoErrors();
    $this->item = Finalist::sole();
    $this->show = route('employer.finalists.show', $this->item);
    $this->assign = route('employer.finalists.assign', $this->item);
    $this->decision = route('employer.finalists.decide', $this->item);
    $this->input = ['revision' => 1, 'due_on' => '2027-01-04', 'reviewer' => $this->recruiter->id];
    $this->evaluation = ['recommendation' => 'advance', 'feedback' => 'Excellent diagnostic process'];
});

test('nomination is position specific and idempotent across inbox, pipeline and record', function () {
    $this->post(route('employer.finalists.store', ['pipeline', $this->card]))->assertRedirect($this->show);
    expect(Finalist::count())->toBe(1);
    foreach ([route('employer.applicants.index'), route('employer.pipeline.index'),
        route('employer.applicants.record', $this->entry), $this->index] as $url) {
        $this->get($url)->assertOk()->assertSee($this->show);
    }
    $this->get($this->show)->assertOk()->assertSee('Alex Applicant')->assertSee('Request an evaluation')
        ->assertHeaderContains('Cache-Control', 'no-store');
    $this->get($this->index.'?listing=999999')->assertDontSee('Alex Applicant');
    $this->actingAs($this->recruiter)->post($this->store)->assertNotFound();
    $this->get($this->show)->assertNotFound();
    $this->actingAs($this->candidate)->get($this->index)->assertForbidden();
    expect($this->entry->fresh()->reviewed_at)->toBeNull()->and($this->item->decisions()->count())->toBe(1);
});

test('only assigned consenting reviewers see a Quick Apply finalist and the owner controls private decisions', function () {
    $this->entry->forceFill(['share_with_recruiter' => false])->save();
    $this->post($this->assign, $this->input)->assertNotFound();
    $this->entry->forceFill(['share_with_recruiter' => true])->save();
    $this->post($this->assign, $this->input)->assertRedirect($this->show);
    $this->post($this->assign, ['revision' => 2] + $this->input)->assertSessionHasErrors('reviewer');
    $review = FinalistReview::sole();
    $submit = route('employer.finalists.submit', [$this->item, $review]);
    $this->patch($submit, $this->evaluation)->assertNotFound();
    $this->actingAs($this->recruiter)->get($this->index.'?status=mine')->assertOk()->assertSee('Alex Applicant');
    $this->get($this->show)->assertOk()->assertSee('Your evaluation')->assertDontSee('Record decision');
    $this->post($this->decision, ['revision' => 2, 'status' => 'offer', 'reason' => 'Test'])->assertNotFound();
    $this->patch($submit, $this->evaluation)->assertRedirect($this->show);
    $this->patch($submit, $this->evaluation)->assertNotFound();
    expect($review->fresh()->getRawOriginal('feedback'))->not->toContain('Excellent');
    $this->actingAs($this->owner)->get($this->show)->assertSee('Excellent diagnostic process')->assertSee('1 of 1 submitted');
    $data = ['status' => 'offer', 'reason' => 'Strong experience'];
    $this->post($this->decision, ['revision' => 2] + $data)->assertSessionHasErrors('revision');
    $this->post($this->decision, ['revision' => 3] + $data)->assertRedirect($this->show);
    $this->get($this->show)->assertOk()->assertSee('Strong experience')->assertSee(route('offers.create', ['application', $this->entry]));
    $this->get(route('offers.create', ['application', $this->entry]))->assertOk()->assertSee('Prepare job offer');
    expect(JobOffer::count())->toBe(0)->and($this->entry->fresh()->status())->toBe('Submitted')
        ->and($this->item->decisions()->latest('id')->first()->getRawOriginal('reason'))->not->toContain('Strong experience');
    $this->actingAs($this->recruiter)->get($this->show)->assertNotFound();
    $this->actingAs($this->owner)->post($this->decision, ['revision' => 4, 'status' => 'review', 'reason' => 'Second look'])->assertRedirect();
    $this->get($this->show)->assertSee('Previous evaluations')->assertSee('Round 2')->assertSee('0 of 0 submitted');
    $this->actingAs($this->candidate)->get(route('candidate.submissions.show', $this->entry))->assertOk()
        ->assertDontSee('Excellent diagnostic process')->assertDontSee('Strong experience');
    expect($this->candidate->notifications()->count())->toBe(0);
});

test('reminders are due once at nine Eastern and cancelled requests are no longer actionable', function () {
    $this->post($this->assign, $this->input)->assertSessionHasNoErrors();
    $review = FinalistReview::sole();
    $notice = new PortalNotice(NoticeTopic::HiringTeam, $this->recruiter->notifications()->sole()->data);
    expect($notice->isActionable($this->recruiter, true))->toBeTrue();
    $this->travelTo(now()->subMinute());
    $this->artisan('recruiting:remind --dry-run')->expectsOutput('0 due records.')->assertSuccessful();
    $this->travelTo(now()->addMinute());
    $this->artisan('recruiting:remind --dry-run')->expectsOutput('1 due records.')->assertSuccessful();
    $this->artisan('recruiting:remind')->expectsOutput('1 new reminders.')->assertSuccessful();
    $this->artisan('recruiting:remind')->expectsOutput('0 new reminders.')->assertSuccessful();
    expect($this->recruiter->notifications()->count())->toBe(2);
    $this->delete(route('employer.finalists.cancel', [$this->item, $review]), ['revision' => 2])->assertRedirect();
    expect($notice->isActionable($this->recruiter, true))->toBeFalse();
    $this->actingAs($this->recruiter)->get($this->show)->assertNotFound();
});

test('stale access cannot disclose or submit evaluations or send reminder notifications', function (string $change) {
    $this->post($this->assign, $this->input)->assertSessionHasNoErrors();
    $review = FinalistReview::sole();
    match ($change) {
        'assignment' => $this->card->forceFill(['assigned_to' => null])->save(),
        'consent' => $this->entry->forceFill(['share_with_recruiter' => false])->save(),
        'withdrawal' => $this->entry->forceFill(['withdrawn_at' => now()])->save(),
        'seat' => $this->seat->forceFill(['role' => 'viewer'])->save(),
        'ownership' => $this->company->forceFill(['user_id' => $this->recruiter->id])->save(),
    };
    $this->actingAs($this->recruiter)->get($this->show)->assertNotFound();
    $this->get($this->index)->assertDontSee('Alex Applicant');
    $this->patch(route('employer.finalists.submit', [$this->item, $review]), $this->evaluation)->assertNotFound();
    $this->artisan('recruiting:remind')->expectsOutput('0 new reminders.')->assertSuccessful();
    expect($review->fresh()->submitted_at)->toBeNull();
})->with(['assignment', 'consent', 'withdrawal', 'seat', 'ownership']);

test('sourced finalists support team feedback and hold or pass without candidate contact or stage changes', function () {
    $profile = CandidateProfile::forceCreate(['user_id' => $this->candidate->id, 'display_name' => 'Alex Profile',
        'handle' => 'alex-finalist', 'visibility' => 'employers', 'intro' => 'Experienced mechanic']);
    $other = JobListing::factory()->published()->remote()->for($this->company)->create();
    $card = PipelineEntry::forceCreate(['user_id' => $this->owner->id, 'employer_id' => $this->company->id,
        'candidate_profile_id' => $profile->id, 'job_listing_id' => $other->id, 'stage' => 'interested']);
    $this->post(route('employer.finalists.store', ['pipeline', $card]))->assertSessionHasNoErrors();
    $item = Finalist::where('job_listing_id', $other->id)->sole();
    $url = route('employer.finalists.show', $item);
    $this->post(route('employer.finalists.assign', $item), $this->input)->assertRedirect($url);
    $this->post(route('employer.finalists.decide', $item), ['revision' => 2, 'status' => 'hold', 'reason' => 'Owner only'])->assertRedirect();
    $this->actingAs($this->recruiter)->get($url)->assertOk()->assertSee('Alex Profile')->assertDontSee('Owner only');
    $this->actingAs($this->owner)->post(route('employer.finalists.decide', $item),
        ['revision' => 3, 'status' => 'pass', 'reason' => 'Availability mismatch'])->assertRedirect();
    expect(FinalistReview::sole()->cancelled_at)->not->toBeNull()
        ->and($card->fresh()->stage->value)->toBe('interested')->and($this->candidate->notifications()->count())->toBe(0);
    $this->get($this->index.'?listing='.$other->id)->assertSee('Alex Profile')->assertDontSee('Alex Applicant');
});
