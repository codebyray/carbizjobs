<?php

use App\Enums\HiringStage;
use App\Enums\NoticeTopic;
use App\Models\ApplicationSubmission;
use App\Models\CandidateInterest;
use App\Models\CandidateProfile;
use App\Models\ContactRequest;
use App\Models\Employer;
use App\Models\EventInvitation;
use App\Models\GeneralApplication;
use App\Models\HiringEvent;
use App\Models\JobInvitation;
use App\Models\JobListing;
use App\Models\PipelineEntry;
use App\Models\PortfolioProject;
use App\Models\User;
use App\Notifications\PortalNotice;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    $this->freezeSecond();
    Notification::fake();
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->candidate = User::factory()->create(['name' => 'Alex Rivera'])->assignRole('candidate');
    $this->company = Employer::factory()->active()->for($this->owner)->create([
        'name' => 'Summit Motors', 'keep_careers_live' => true, 'accept_general_applications' => true,
    ]);
    $this->job = JobListing::factory()->remote()->published()->for($this->company)->create(['title' => 'Parts Manager', 'first_published_at' => now()]);
    $this->position = route('candidate.interests.create', [$this->company->profile_slug, $this->job->id]);
    $this->general = route('candidate.interests.create', $this->company->profile_slug);
    $this->data = ['interest_body' => 'I have worked in parts for four years.', 'sharing' => 'intro', 'consent' => 1];
    $this->sendInterest = function ($url, $extra = []) {
        $recipient = $this->actingAs($this->candidate)->get($url)->assertOk()->viewData('recipient');
        $this->post($url, $extra + $this->data + ['recipient' => $recipient])->assertSessionHasNoErrors()->assertRedirect();
        $entry = CandidateInterest::latest('id')->firstOrFail();
        $this->receipt = route('candidate.interests.show', $entry);
        $this->review = route('employer.interests.show', $entry);

        return $entry;
    };
    $this->invite = ['action' => 'invite', 'job_listing_id' => $this->job->id];
});

test('a private introduction requires consent, creates no application and can be removed', function () {
    $this->get($this->general)->assertRedirect(route('login'));
    $this->actingAs($this->owner)->get($this->position)->assertForbidden();
    $this->actingAs($this->candidate)->get($this->company->publicUrl())->assertOk()->assertSee($this->general);
    $this->get($this->job->publicUrl())->assertOk()->assertSee($this->position);
    $data = $this->data + ['recipient' => $this->get($this->general)->assertOk()->viewData('recipient')];
    $this->post($this->general, ['consent' => 0, 'sharing' => 'profile', 'interest_body' => 'Contact alex@example.org'] + $data)
        ->assertSessionHasErrors(['consent', 'sharing', 'interest_body'])->assertSessionMissing('_old_input.interest_body');
    $this->post($this->position, $data)->assertSessionHasErrors('recipient');
    $entry = ($this->sendInterest)($this->general);
    $this->post($this->general, $data)->assertRedirect($this->receipt);
    $this->get($this->general)->assertRedirect($this->receipt);
    $this->get(route('candidate.interests.index'))->assertOk()->assertSee($this->receipt);
    expect(CandidateInterest::sole()->community_at)->toBeNull()
        ->and(DB::table('candidate_interests')->value('introduction'))->not->toContain('four years', 'Alex Rivera')
        ->and(ApplicationSubmission::count() + GeneralApplication::count() + ContactRequest::count() + CandidateProfile::count())->toBe(0);
    $notice = $this->owner->inbox()->sole();
    $delivery = new PortalNotice(NoticeTopic::ApplicantActivity, $notice->data);
    expect($delivery->isActionable($this->owner))->toBeTrue()
        ->and(json_encode($notice->data))->not->toContain('Alex Rivera', 'four years');
    $this->actingAs($this->owner)->get(route('employer.interests.index', ['status' => 'new']))->assertOk()->assertSee($this->review);
    $this->get($this->review)->assertOk()->assertSee('Alex Rivera')->assertSee('four years')->assertDontSee($this->candidate->email)->assertDontSee('Add to pipeline');
    $this->patch($this->review, ['action' => 'review'])->assertSessionHasNoErrors();
    $this->actingAs($this->candidate)->get($this->receipt)->assertOk()->assertSee('Reviewed');
    $this->patch($this->receipt, ['action' => 'withdraw'])->assertRedirect($this->receipt);
    expect($entry->refresh()->introduction)->toBeNull()->and($delivery->isActionable($this->owner))->toBeFalse();
    $this->actingAs($this->owner)->get($this->review)->assertNotFound();
});

test('an invitation is limited to the requested publication, counts as outreach and expires', function () {
    $entry = ($this->sendInterest)($this->position);
    $other = JobListing::factory()->remote()->published()->for($this->company)->create();
    $this->actingAs($this->owner)->patch($this->review, ['job_listing_id' => $other->id] + $this->invite)->assertNotFound();
    $this->patch($this->review, $this->invite)->assertSessionHasNoErrors()->assertRedirect($this->review);
    $this->patch($this->review, $this->invite)->assertSessionHasErrors('action');
    expect(CandidateInterest::invited()->sole()->id)->toBe($entry->id)
        ->and(JobInvitation::count() + ApplicationSubmission::count() + PipelineEntry::count())->toBe(0);
    $notice = new PortalNotice(NoticeTopic::JobInvitations, $this->candidate->inbox()->sole()->data);
    expect($notice->isActionable($this->candidate))->toBeTrue();
    $this->actingAs($this->candidate)->get($this->receipt)->assertOk()->assertSee('View job and apply')->assertSee($this->job->publicUrl());
    expect(DB::table('company_contact_usage')->where('employer_id', $this->company->id)->value('contacts'))->toBe(1);
    $this->travel(JobInvitation::VALID_DAYS)->days();
    expect($notice->isActionable($this->candidate))->toBeFalse();
    $this->get($this->receipt)->assertDontSee('View job and apply');
});

test('current visibility and an explicit shared profile control portfolio and pipeline access', function () {
    $profile = CandidateProfile::forceCreate(['user_id' => $this->candidate->id, 'handle' => 'alex-r',
        'display_name' => 'Alex R', 'visibility' => 'employers', 'discoverable' => true]);
    $project = PortfolioProject::forceCreate(['user_id' => $this->candidate->id, 'title' => 'Exhaust rebuild',
        'details' => ['description' => 'Built a jig'], 'visibility' => 'employers']);
    $entry = ($this->sendInterest)($this->position, ['sharing' => 'portfolio']);
    $card = ['interest' => $entry->id, 'candidate_profile_id' => $profile->id, 'job_listing_id' => $this->job->id, 'stage' => 'interested'];
    $pipeline = route('employer.pipeline.store');
    $this->actingAs($this->owner)->get($this->review)->assertOk()->assertSee($profile->url().'#portfolio')->assertSee('Add to pipeline');
    $project->forceFill(['visibility' => 'private'])->save();
    $this->get($this->review)->assertDontSee($profile->url().'#portfolio');
    $profile->forceFill(['visibility' => 'private'])->save();
    $this->get($this->review)->assertDontSee($profile->url())->assertDontSee('Add to pipeline');
    $this->post($pipeline, $card)->assertNotFound();
    $profile->forceFill(['visibility' => 'employers'])->save();
    $this->post($pipeline, ['stage' => 'hired'] + $card)->assertNotFound();
    $this->post($pipeline, $card)->assertRedirect()->assertSessionHasNoErrors();
    expect(PipelineEntry::sole()->stage)->toBe(HiringStage::Interested);
    $this->actingAs($this->candidate)->patch($this->receipt, ['action' => 'unshare'])->assertRedirect();
    $this->actingAs($this->owner)->get($this->review)->assertDontSee($profile->url());
    $this->post($pipeline, $card)->assertNotFound();
});

test('community invitations require live consent and a company match', function () {
    $event = HiringEvent::forceCreate(['title' => 'Service open house', 'slug' => 'service-open-house', 'employer_id' => $this->company->id,
        'owner_id' => $this->owner->id, 'format' => 'virtual', 'description' => 'Meet our team', 'instructions' => 'Register online',
        'timezone' => 'America/Chicago', 'starts_at' => now()->addWeek(), 'ends_at' => now()->addWeek()->addHour(),
        'published_at' => now(), 'accept_rsvps' => true, 'capacity' => 2]);
    ($this->sendInterest)($this->position);
    expect(EventInvitation::audience($event, $this->owner, 'interests')->exists())->toBeFalse();
    $member = ($this->sendInterest)($this->general, ['community' => 1]);
    $this->actingAs($this->owner)->get(route('employer.events.promote', [$event, 'audience' => 'interests']))->assertOk()->assertSee('Alex Rivera');
    $this->post(route('employer.events.invite', $event), ['revision' => 1, 'audience' => 'interests', 'recipients' => [$member->id]])->assertSessionHasNoErrors();
    expect(EventInvitation::pendingFor($this->candidate)->sole()->candidate_interest_id)->toBe($member->id);
    $this->actingAs($this->candidate)->patch($this->receipt, ['action' => 'leave'])->assertRedirect();
    expect(EventInvitation::pendingFor($this->candidate)->exists())->toBeFalse()
        ->and(CandidateInterest::receivedBy($this->owner)->count())->toBe(2);
});

test('company invitations respect pending requests, contact limits and blocks', function () {
    $entry = ($this->sendInterest)($this->general, ['community' => 1]);
    $profile = CandidateProfile::forceCreate(['user_id' => $this->candidate->id, 'handle' => 'alex-r', 'display_name' => 'Alex R', 'visibility' => 'private']);
    $contact = ContactRequest::forceCreate(['candidate_profile_id' => $profile->id, 'employer_id' => $this->company->id,
        'sender_id' => $this->owner->id, 'status' => 'pending', 'introduction' => 'A separate contact request.']);
    $this->actingAs($this->owner)->patch($this->review, $this->invite)->assertSessionHasErrors('action');
    $contact->forceFill(['status' => 'accepted'])->save();
    config(['recruiting.hourly_limit' => 1]);
    $this->patch($this->review, $this->invite)->assertSessionHasErrors('limit');
    expect($entry->refresh()->invited_at)->toBeNull();
    $this->actingAs($this->candidate)->patch(route('candidate.contacts.respond', $contact), ['action' => 'block'])->assertRedirect();
    $this->get($this->general)->assertNotFound();
    $this->actingAs($this->owner)->get($this->review)->assertNotFound();
    expect($entry->refresh()->introduction)->toBeNull()->and($entry->community_at)->toBeNull();
});

test('company introductions can be invited to one live company opening and closed', function () {
    $entry = ($this->sendInterest)($this->general);
    $otherCompany = Employer::factory()->active()->for($this->owner)->create();
    $job = JobListing::factory()->remote()->published()->for($otherCompany)->create();
    $this->actingAs($this->owner)->patch($this->review, ['job_listing_id' => $job->id] + $this->invite)->assertNotFound();
    $this->patch($this->review, $this->invite)->assertSessionHasNoErrors();
    $this->actingAs($this->candidate)->get($this->receipt)->assertSee($this->job->publicUrl());
    $this->job->forceFill(['expires_at' => now()->addHour()])->save();
    $this->travel(1)->hour();
    $this->get($this->receipt)->assertDontSee('View job and apply');
    $this->actingAs($this->owner)->patch($this->review, ['action' => 'close'])->assertRedirect(route('employer.interests.index'));
    expect($entry->refresh()->introduction)->toBeNull();
    $this->get($this->review)->assertNotFound();
});

test('closed, confidential, reassigned and unrelated openings cannot expose interest', function () {
    $other = User::factory()->create()->assignRole('employer');
    $company = Employer::factory()->active()->for($other)->create(['keep_careers_live' => true]);
    $this->actingAs($this->candidate)->get(route('candidate.interests.create', [$company->profile_slug, $this->job->id]))->assertNotFound();
    ($this->sendInterest)($this->position);
    $this->actingAs($other)->get($this->review)->assertNotFound();
    $this->actingAs(User::factory()->create()->assignRole('candidate'))->get($this->receipt)->assertNotFound();
    $this->job->forceFill(['is_confidential' => true])->save();
    $this->actingAs($this->owner)->get($this->review)->assertNotFound();
    $this->actingAs($this->candidate)->get($this->position)->assertNotFound();
    $this->job->forceFill(['is_confidential' => false, 'published_at' => now()->subDay()])->save();
    $this->actingAs($this->owner)->get($this->review)->assertNotFound();
    ($this->sendInterest)($this->general);
    $this->company->forceFill(['user_id' => $other->id])->save();
    $this->actingAs($other)->get($this->review)->assertNotFound();
    $this->actingAs($this->owner)->get($this->review)->assertNotFound();
});
