<?php

use App\Enums\HiringStage;
use App\Enums\LinkType;
use App\Enums\NoticeTopic;
use App\Models\ApplicationSubmission;
use App\Models\CandidateProfile;
use App\Models\ContactRequest;
use App\Models\Employer;
use App\Models\JobInvitation;
use App\Models\JobInvitationTemplate;
use App\Models\JobListing;
use App\Models\PipelineEntry;
use App\Models\PlatformSetting;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Notifications\PortalNotice;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->freezeSecond();
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    Notification::fake();
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->company = Employer::factory()->active()->for($this->owner)->create(['name' => 'Summit Motors']);
    $this->candidate = User::factory()->create()->assignRole('candidate');
    $this->profile = CandidateProfile::forceCreate([
        'user_id' => $this->candidate->id, 'display_name' => 'Alex Rivera', 'handle' => 'alex-rivera',
        'headline' => 'Service advisor', 'visibility' => 'employers', 'accepts_contact' => true, 'discoverable' => true,
    ]);
    $this->job = JobListing::factory()->remote()->published()->for($this->company)->create([
        'title' => 'Service Advisor', 'link_type' => LinkType::OnSite, 'apply_url' => null,
    ]);
    $this->data = ['employer_id' => $this->company->id, 'job_listing_id' => $this->job->id,
        'message' => 'Hi {first_name}, join us at {company} as a {job} to help our customers.'];
    $this->store = route('employer.invitations.store', $this->profile);
    $this->sent = route('employer.invitations.index');
    $this->inbox = route('candidate.invitations.index');
    $this->send = function (array $extra = []) {
        $this->actingAs($this->owner)->post($this->store, $extra + $this->data)->assertSessionHasNoErrors()->assertRedirect();

        return JobInvitation::sole();
    };
    $this->reply = fn ($invite, $choice) => $this->actingAs($this->candidate)
        ->patch(route('candidate.invitations.respond', $invite), ['action' => $choice]);
    $this->apply = fn ($job) => $this->actingAs($this->candidate)->post(route('candidate.submissions.store', $job), [
        'experience' => 'Five years at a service desk.', 'consent' => '1', 'published_at' => $job->published_at->timestamp,
        'version' => $job->applicationVersion($this->candidate),
    ])->assertSessionHasNoErrors()->assertRedirect();
});

test('a job invitation preserves manual stages and external application destinations', function () {
    $this->job->forceFill(['link_type' => LinkType::Apply, 'apply_url' => 'https://example.org/job'])->save();
    $card = PipelineEntry::forceCreate([
        'job_listing_id' => $this->job->id, 'employer_id' => $this->company->id, 'user_id' => $this->owner->id,
        'candidate_profile_id' => $this->profile->id, 'stage' => HiringStage::Shortlisted, 'auto_advance' => false,
    ]);
    $invite = ($this->send)(['pipeline' => 1]);
    ($this->reply)($invite, 'accept')->assertSessionHasNoErrors();
    $this->get($this->inbox)->assertOk()->assertSee('View job and apply')->assertSee($this->job->publicUrl())
        ->assertDontSee(route('candidate.submissions.create', $this->job));
    expect($card->refresh()->stage)->toBe(HiringStage::Shortlisted)->and(PipelineEntry::count())->toBe(1);
});

test('accepted contacts can be invited and a later account block closes the invitation', function () {
    $contact = ContactRequest::forceCreate(['candidate_profile_id' => $this->profile->id, 'employer_id' => $this->company->id,
        'sender_id' => $this->owner->id, 'status' => 'accepted', 'introduction' => 'We have an exciting role.']);
    $this->actingAs($this->owner)->get(route('employer.contacts.index'))->assertOk()->assertSee('Invite to apply');
    $invite = ($this->send)();
    $this->actingAs($this->candidate)->patch(route('candidate.contacts.respond', $contact), ['action' => 'block'])->assertSessionHasNoErrors();
    expect($invite->refresh()->status)->toBe('closed');
    ($this->reply)($invite, 'accept')->assertNotFound();
    $this->actingAs($this->owner)->get($this->sent)->assertDontSee($invite->message);
});

test('turning off discovery closes pending invitations and previous notification preferences are respected', function () {
    $this->candidate->forceFill(['notification_preferences' => ['employer_inquiries' => ['inbox' => false, 'mail' => false]]])->save();
    $invite = ($this->send)();
    expect($this->candidate->notifications()->count())->toBe(0);
    $this->actingAs($this->candidate)->patch(route('candidate.profile.visibility'), ['visibility' => 'private', 'revision' => 1])->assertSessionHasNoErrors();
    expect($invite->refresh()->status)->toBe('closed');
    ($this->reply)($invite, 'accept')->assertNotFound();
});

test('invitation acceptance and Quick Apply are separate actions on one pipeline card', function () {
    $this->actingAs($this->owner)->get($this->profile->url())->assertOk()->assertSee('Invite to apply');
    $this->get(route('employer.invitations.compose', [$this->profile, 'job' => $this->job->id]))->assertOk()->assertSee('Invitation preview');
    $invite = ($this->send)(['pipeline' => 1]);
    $card = PipelineEntry::sole();
    expect($invite->message)->toBe('Hi Alex, join us at Summit Motors as a Service Advisor to help our customers.')
        ->and($invite->getRawOriginal('message'))->not->toContain('Hi Alex')
        ->and($card->stage)->toBe(HiringStage::Contacted)
        ->and(DB::table('company_contact_usage')->value('contacts'))->toBe(1);
    $this->get($this->sent)->assertOk()->assertSee('Alex Rivera')->assertSee(route('employer.pipeline.record', $card));
    $this->get(route('employer.pipeline.record', $card))->assertOk()->assertSee('Waiting for an invitation response')->assertSee('View invitation');
    $this->actingAs($this->candidate)->get($this->inbox)->assertOk()->assertSee($invite->message)->assertSee('Accept invitation');
    $notice = new PortalNotice(NoticeTopic::JobInvitations, $this->candidate->notifications()->sole()->data);
    expect($notice->isActionable($this->candidate, true))->toBeTrue();
    ($this->reply)($invite, 'accept')->assertSessionHasNoErrors();
    expect($notice->isActionable($this->candidate, true))->toBeFalse()
        ->and($card->refresh()->stage)->toBe(HiringStage::Interested)
        ->and($invite->refresh()->status)->toBe('accepted')
        ->and($invite->responded_at)->not->toBeNull()
        ->and(ContactRequest::count())->toBe(0)->and(ApplicationSubmission::count())->toBe(0);
    $this->get($this->inbox.'?status=accepted')->assertOk()->assertSee(route('candidate.submissions.create', $this->job));
    ($this->reply)($invite, 'decline')->assertNotFound();
    ($this->apply)($this->job);
    $submission = ApplicationSubmission::sole();
    expect($invite->refresh()->application_submission_id)->toBe($submission->id)
        ->and($card->refresh()->application_submission_id)->toBe($submission->id)
        ->and(PipelineEntry::count())->toBe(1);
    $this->get($this->inbox.'?status=applied')->assertSee(route('candidate.submissions.show', $submission));
    $this->actingAs($this->owner)->get(route('employer.pipeline.record', [$card, 'tab' => 'activity', 'type' => 'invitations']))
        ->assertOk()->assertSee('Invitation to apply sent')->assertSee('Job invitation accepted')->assertDontSee($invite->message);
    $this->actingAs($this->owner)->get($this->sent.'?status=applied')->assertSee(route('employer.applicants.record', $submission));
    $this->post($this->store, $this->data)->assertSessionHasErrors('job_listing_id');
    $this->actingAs($this->candidate)->patch(route('candidate.submissions.withdraw', $submission))->assertSessionHasNoErrors();
    $this->actingAs($this->owner)->get($this->sent)->assertOk()->assertDontSee(route('employer.applicants.record', $submission));
    expect($card->refresh()->application_submission_id)->toBeNull();
});

test('a direct application is attributed only to its invitation and does not imply acceptance', function () {
    $invite = ($this->send)();
    $other = JobListing::factory()->remote()->published()->for($this->company)->create(['link_type' => LinkType::OnSite, 'apply_url' => null]);
    ($this->apply)($other);
    expect($invite->refresh()->application_submission_id)->toBeNull();
    ($this->apply)($this->job);
    expect($invite->refresh()->application_submission_id)->toBe($this->job->submissions()->sole()->id)
        ->and($invite->responded_at)->toBeNull()->and(PipelineEntry::count())->toBe(0);
    ($this->reply)($invite, 'accept')->assertNotFound();
});

test('invitations are private and pending and declined outreach enforce shared cooldowns', function () {
    $invite = ($this->send)();
    $this->post($this->store, $this->data)->assertSessionHasErrors('candidate');
    $this->actingAs(User::factory()->create()->assignRole('employer'))->get($this->sent)->assertOk()->assertDontSee($invite->message);
    $this->post($this->store, $this->data)->assertNotFound();
    $this->actingAs(User::factory()->create()->assignRole('candidate'))->get($this->inbox)->assertDontSee($invite->message);
    $this->patch(route('candidate.invitations.respond', $invite), ['action' => 'accept'])->assertNotFound();
    $this->post($this->store, $this->data)->assertForbidden();
    $contact = route('candidates.contact', $this->profile->handle);
    $payload = ['employer_id' => $this->company->id, 'introduction' => 'Your experience would fit our shop.'];
    $this->actingAs($this->owner)->postJson($contact, $payload)->assertUnprocessable();
    ($this->reply)($invite, 'decline')->assertSessionHasNoErrors();
    $this->actingAs($this->owner)->get($this->sent.'?status=declined')->assertSee($invite->message);
    $this->postJson($contact, $payload)->assertUnprocessable();
    $this->post($this->store, $this->data)->assertSessionHasErrors('candidate');
    expect(DB::table('company_contact_usage')->value('contacts'))->toBe(1);
});

test('only opted in candidates and eligible listings can be invited', function () {
    $this->actingAs($this->owner);
    foreach (['visibility' => 'private', 'discoverable' => false, 'accepts_contact' => false] as $key => $value) {
        CandidateProfile::whereKey($this->profile)->update([$key => $value]);
        $this->post($this->store, $this->data)->assertSessionHasErrors('candidate');
        CandidateProfile::whereKey($this->profile)->update([$key => $this->profile->$key]);
    }
    $this->post($this->store, ['message' => 'Contact us at test@example.com today.'] + $this->data)->assertSessionHasErrors('message');
    $other = Employer::factory()->active()->for($this->owner)->create();
    $this->post($this->store, ['employer_id' => $other->id] + $this->data)->assertSessionHasErrors('job_listing_id');
    JobListing::whereKey($this->job)->update(['is_confidential' => true]);
    $this->post($this->store, $this->data)->assertSessionHasErrors('job_listing_id');
    JobListing::whereKey($this->job)->update(['is_confidential' => false]);
    ($this->apply)($this->job);
    $this->actingAs($this->owner)->post($this->store, $this->data)->assertSessionHasErrors('job_listing_id');
    expect(JobInvitation::count())->toBe(0)->and(DB::table('company_contact_usage')->count())->toBe(0);
});

test('an existing contact block or pending introduction prevents a new invitation', function (string $status) {
    ContactRequest::forceCreate(['candidate_profile_id' => $this->profile->id, 'employer_id' => $this->company->id,
        'sender_id' => $this->owner->id, 'status' => $status, 'introduction' => 'We have an exciting role.']);
    $this->actingAs($this->owner)->post($this->store, $this->data)->assertSessionHasErrors('candidate');
    expect(JobInvitation::count())->toBe(0);
})->with(['blocked', 'pending']);

test('a closed or expired opening disables response and queued delivery', function (string $change) {
    $invite = ($this->send)();
    match ($change) {
        'time' => $this->travel(15)->days(),
        'confidential' => JobListing::whereKey($this->job)->update(['is_confidential' => true]),
        'republished' => JobListing::whereKey($this->job)->update(['published_at' => now()->subMonth()]),
        'private' => CandidateProfile::whereKey($this->profile)->update(['visibility' => 'private']),
    };
    $notice = new PortalNotice(NoticeTopic::JobInvitations, $this->candidate->notifications()->sole()->data);
    expect($notice->isActionable($this->candidate, true))->toBeFalse();
    ($this->reply)($invite, 'accept')->assertNotFound();
    $this->get($this->inbox.'?status=closed')->assertOk()->assertSee('Closed')->assertDontSee('Accept invitation');
})->with(['time', 'confidential', 'republished', 'private']);

test('templates are personal and their rendered content is validated again', function () {
    $data = ['name' => 'Advisor intro', 'message' => $this->data['message']];
    $this->actingAs($this->owner)->post(route('employer.invitations.templates.store'), $data)->assertSessionHasNoErrors();
    $template = JobInvitationTemplate::sole();
    $url = route('employer.invitations.templates.update', $template);
    $this->get(route('employer.invitations.templates'))->assertOk()->assertSee($data['name']);
    $this->put($url, ['name' => 'New intro'] + $data)->assertSessionHasNoErrors();
    $this->actingAs(User::factory()->create()->assignRole('employer'))->get(route('employer.invitations.templates'))->assertDontSee('New intro');
    $this->delete($url)->assertNotFound();
    $this->put($url, $data)->assertNotFound();
    $this->actingAs($this->owner)->delete($url)->assertSessionHasNoErrors();
    expect(JobInvitationTemplate::count())->toBe(0);
    JobListing::whereKey($this->job)->update(['title' => 'See https://example.com']);
    $this->post($this->store, $this->data)->assertSessionHasErrors('message');
});

test('plan limits and rolling contact limits also apply to invitations', function () {
    $settings = PlatformSetting::findOrFail(1);
    $settings->forceFill(['options' => ['enforce_plans' => true] + $settings->options])->save();
    SubscriptionPlan::free()->forceFill(['monthly_contacts' => 0])->save();
    $this->actingAs($this->owner)->postJson($this->store, $this->data)->assertStatus(429);
    SubscriptionPlan::free()->forceFill(['monthly_contacts' => 5])->save();
    config(['recruiting.hourly_limit' => 1]);
    ($this->send)();
    $other = CandidateProfile::forceCreate([
        'user_id' => User::factory()->create()->assignRole('candidate')->id, 'display_name' => 'Casey Candidate',
        'handle' => 'casey-candidate', 'headline' => 'Mechanic', 'visibility' => 'employers', 'accepts_contact' => true, 'discoverable' => true,
    ]);
    $this->postJson(route('candidates.contact', $other->handle), ['employer_id' => $this->company->id, 'introduction' => $this->data['message']])->assertStatus(429);
    $this->postJson(route('employer.invitations.store', $other), $this->data)->assertStatus(429);
    expect(DB::table('company_contact_usage')->value('contacts'))->toBe(1);
});
