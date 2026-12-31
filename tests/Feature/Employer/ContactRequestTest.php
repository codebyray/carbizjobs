<?php

use App\Jobs\DeliverNotice;
use App\Models\CandidateProfile;
use App\Models\ContactRequest;
use App\Models\Employer;
use App\Models\JobListing;
use App\Models\PipelineEntry;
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
    $this->employer = User::factory()->create()->assignRole('employer');
    $this->company = Employer::factory()->active()->for($this->employer)->create(['name' => 'Oakland Motors']);
    $this->candidate = User::factory()->create()->assignRole('candidate');
    $this->profile = CandidateProfile::forceCreate([
        'user_id' => $this->candidate->id, 'handle' => 'alex-rivera', 'display_name' => 'Alex Rivera', 'headline' => 'Shop foreman',
        'intro' => 'I work on trucks.', 'visibility' => 'employers', 'discoverable' => true, 'accepts_contact' => true,
    ]);
    $this->payload = ['employer_id' => $this->company->id, 'introduction' => 'Your diesel experience is a great match for our service team.'];
    $this->store = route('candidates.contact', $this->profile->handle);
    $this->incoming = route('candidate.contacts.index');
    $this->outgoing = route('employer.contacts.index');
    $this->send = function () {
        $this->actingAs($this->employer)->postJson($this->store, $this->payload)->assertCreated();

        return ContactRequest::latest('id')->firstOrFail();
    };
    $this->decide = fn ($contact, $action) => $this->actingAs($this->candidate)->patch(route('candidate.contacts.respond', $contact->id), ['action' => $action]);
    $this->remote = ['workplace' => 'remote', 'city' => null, 'state_code' => null, 'zip_code' => null];
});

test('candidate records distinguish contact consent by company and protect private shortlists', function () {
    $first = ($this->send)();
    $this->actingAs($this->candidate)->get($this->incoming)->assertSee('other jobs at Oakland Motors');
    ($this->decide)($first, 'accept')->assertSessionHasNoErrors();
    $this->actingAs($this->employer);
    $saved = $this->employer->savedCandidates()->create(['candidate_profile_id' => $this->profile->id]);
    $saved->forceFill(['note' => 'Private shortlist note'])->save();
    $second = Employer::factory()->active()->for($this->employer)->create(['name' => 'Northline Motors']);
    foreach ([$this->company, $this->company, $second] as $i => $company) {
        $job = JobListing::factory()->for($company)->published()->create(['title' => 'Technician '.$i] + $this->remote);
        $card = PipelineEntry::forceCreate([
            'job_listing_id' => $job->id, 'employer_id' => $company->id, 'user_id' => $this->employer->id,
            'candidate_profile_id' => $this->profile->id, 'stage' => 'interviewing',
        ]);
        $urls[] = route('employer.pipeline.record', $card);
    }
    $record = route('employer.shortlists.record', $saved);
    $this->get(route('employer.shortlists.index'))->assertOk()->assertSee($record);
    $this->get($record)->assertOk()->assertSee('Private shortlist note')->assertSee($urls[0])->assertSee($urls[1])->assertSee($urls[2])
        ->assertSee('Open conversation');
    $this->get($urls[0])->assertOk()->assertSee($urls[1])->assertDontSee($urls[2])->assertSee('Schedule interview')
        ->assertSee(route('messages.show', $first->id))->assertDontSee('Private shortlist note');
    $this->get($urls[2])->assertOk()->assertSee('Northline Motors')->assertSee('Request contact')
        ->assertDontSee('Open conversation')->assertDontSee('Schedule interview')->assertDontSee($urls[0]);
    $this->actingAs(User::factory()->create()->assignRole('employer'))->get($record)->assertNotFound();
    $this->profile->forceFill(['visibility' => 'private'])->save();
    $this->actingAs($this->employer)->get($record)->assertNotFound();
    $this->get($urls[0])->assertNotFound();
});

test('contact requires explicit consent on a visible profile and current verified company approval', function () {
    $this->profile->forceFill(['accepts_contact' => false])->save();
    $this->postJson($this->store, $this->payload)->assertUnauthorized();
    $this->actingAs($this->employer)->get($this->profile->url())->assertOk()->assertDontSee('data-contact-url');
    $this->postJson($this->store, $this->payload)->assertNotFound();
    $this->actingAs($this->candidate)->get(route('candidate.profile.edit'))->assertSee('Allow contact requests');
    $this->postJson($this->store, $this->payload)->assertForbidden();
    $this->patch(route('candidate.profile.visibility'), ['visibility' => 'public', 'revision' => 1, 'accepts_contact' => 1, 'discoverable' => 1])->assertSessionHasNoErrors();
    $this->actingAs($this->employer)->get($this->profile->url())->assertOk()->assertSee('data-contact-url');
    $this->get(route('candidates.index'))->assertOk()->assertSee($this->store);
    $this->putJson(route('candidates.save', $this->profile->handle))->assertOk();
    $this->get(route('employer.shortlists.index'))->assertOk()->assertSee(route('employer.contacts.store', $this->profile->handle));
    $unapproved = User::factory()->create()->assignRole('employer');
    $pending = Employer::factory()->for($unapproved)->create();
    $this->actingAs($unapproved)->get($this->profile->url())->assertDontSee('data-contact-url');
    $this->postJson($this->store, ['employer_id' => $pending->id] + $this->payload)->assertNotFound();
    $this->postJson($this->store, $this->payload)->assertNotFound();
    $this->actingAs($this->candidate)->patch(route('candidate.profile.visibility'), ['visibility' => 'private', 'revision' => 2, 'accepts_contact' => 1])->assertSessionHasNoErrors();
    expect($this->profile->refresh()->accepts_contact)->toBeFalse();
    $this->actingAs($this->employer)->postJson($this->store, $this->payload)->assertNotFound();
    $this->assertDatabaseCount('contact_requests', 0);
});

test('an introduction is private, optional jobs must belong to the selected company and the candidate can accept once', function () {
    $job = JobListing::factory()->for($this->company)->published()->create($this->remote);
    $foreign = JobListing::factory()->published()->create($this->remote);
    $confidential = JobListing::factory()->for($this->company)->published()->create($this->remote + ['is_confidential' => true]);
    $draft = JobListing::factory()->for($this->company)->create($this->remote);
    $this->actingAs($this->employer);
    foreach ([$foreign, $draft, $confidential] as $invalid) {
        $this->postJson($this->store, ['job_listing_id' => $invalid->id] + $this->payload)->assertJsonValidationErrors('job_listing_id');
    }
    $this->postJson(route('employer.contacts.store', $this->profile->handle), ['job_listing_id' => $job->id] + $this->payload)->assertCreated();
    $contact = ContactRequest::sole();
    expect(DB::table('contact_requests')->value('introduction'))->not->toContain('diesel experience');
    $this->get($this->outgoing)->assertOk()->assertSee('Alex Rivera')->assertSee('Pending')->assertDontSee($this->candidate->email);
    $this->get($this->profile->url())->assertDontSee('data-contact-url');
    $this->get($this->incoming)->assertForbidden();
    $this->actingAs($this->candidate)->get($this->incoming)->assertOk()->assertSee($this->payload['introduction'])
        ->assertSee('Oakland Motors')->assertSee($job->publicUrl())->assertSee('data-confirm', false)->assertDontSee($this->employer->email);
    $notice = $this->candidate->inbox()->sole();
    expect(json_encode($notice->data))->not->toContain('diesel experience');
    (new DeliverNotice($notice->id))->handle();
    Notification::assertSentTo($this->candidate, PortalNotice::class);
    ($this->decide)($contact, 'accept')->assertSessionHas('notice');
    ($this->decide)($contact, 'decline')->assertSessionHasErrors('action');
    expect($contact->refresh()->status)->toBe('accepted');
    $reply = $this->employer->inbox()->sole();
    (new DeliverNotice($reply->id))->handle();
    Notification::assertSentTo($this->employer, PortalNotice::class);
    $this->actingAs($this->employer)->get($this->outgoing)->assertSee('Accepted');
    $this->postJson($this->store, $this->payload)->assertJsonValidationErrors('candidate');
});

test('an introduction for a second company needs independent consent and blocking either thread closes both', function () {
    $first = ($this->send)();
    ($this->decide)($first, 'accept')->assertSessionHasNoErrors();
    $company = Employer::factory()->active()->for($this->employer)->create(['name' => 'Northline Motors']);
    $job = JobListing::factory()->for($company)->published()->create($this->remote);
    $card = PipelineEntry::forceCreate([
        'job_listing_id' => $job->id, 'employer_id' => $company->id, 'user_id' => $this->employer->id,
        'candidate_profile_id' => $this->profile->id, 'stage' => 'interviewing',
    ]);
    $pipeline = route('employer.pipeline.index');
    $this->actingAs($this->employer)->get($pipeline)->assertOk()->assertSee('Your conversation is with Oakland Motors.')
        ->assertSee('Request contact')->assertDontSee(route('interviews.create', $card));
    $this->postJson($this->store, $this->payload)->assertJsonValidationErrors('candidate');
    $this->postJson($this->store, ['employer_id' => $company->id, 'job_listing_id' => $job->id] + $this->payload)->assertCreated();
    $this->get($pipeline)->assertSee('Contact pending')->assertDontSee('Request contact');
    $second = ContactRequest::latest('id')->first();
    ($this->decide)($second, 'accept')->assertSessionHasNoErrors();
    $this->actingAs($this->employer)->get($pipeline)->assertOk()->assertSee(route('interviews.create', $card));
    expect(ContactRequest::conversationsFor($this->employer)->count())->toBe(2);
    ($this->decide)($first, 'block')->assertSessionHasNoErrors();
    expect(ContactRequest::conversationsFor($this->employer)->count())->toBe(0)
        ->and($second->refresh()->status)->toBe('closed');
    ($this->decide)($second, 'block')->assertSessionHasErrors('action');
    $this->get($this->incoming.'?status=blocked')->assertSee('Unblock employer');
    ($this->decide)($first, 'unblock')->assertSessionHasNoErrors();
    $this->actingAs($this->employer)->postJson($this->store, $this->payload)->assertJsonValidationErrors('candidate');
});

test('only the recipient can respond and blocks apply to every company on the sending account', function () {
    $contact = ($this->send)();
    $this->actingAs(User::factory()->create()->assignRole('candidate'))->get($this->incoming)->assertDontSee('diesel experience');
    $this->patch(route('candidate.contacts.respond', $contact->id), ['action' => 'accept'])->assertNotFound();
    $this->actingAs(User::factory()->create()->assignRole('employer'))->get($this->outgoing)->assertDontSee('diesel experience');
    ($this->decide)($contact, 'block')->assertSessionHas('notice');
    $this->get($this->incoming.'?status=blocked')->assertSee('Unblock employer');
    $this->travel(45)->days();
    $other = Employer::factory()->active()->for($this->employer)->create();
    $this->actingAs($this->employer)->postJson($this->store, ['employer_id' => $other->id] + $this->payload)->assertJsonValidationErrors('candidate');
    $this->get($this->outgoing)->assertSee('Closed')->assertDontSee('Blocked');
    expect($this->employer->inbox()->count())->toBe(0);
    ($this->decide)($contact, 'unblock')->assertSessionHas('notice');
    $this->travel(31)->days();
    $new = ($this->send)();
    ($this->decide)($contact, 'block')->assertSessionHasErrors('action');
    ($this->decide)($new, 'decline')->assertSessionHas('notice');
    $this->actingAs($this->employer)->postJson($this->store, $this->payload)->assertJsonValidationErrors('candidate');
    expect($this->employer->inbox()->count())->toBe(1);
});

test('opting out closes pending requests and stops queued delivery, and private profiles leave sent results', function () {
    $contact = ($this->send)();
    $notice = $this->candidate->inbox()->sole();
    $this->actingAs($this->candidate)->patch(route('candidate.profile.visibility'), ['visibility' => 'private', 'revision' => 1])->assertSessionHasNoErrors();
    expect($contact->refresh()->status)->toBe('closed');
    (new DeliverNotice($notice->id))->handle();
    expect($notice->refresh()->mail_status)->toBe('skipped');
    ($this->decide)($contact, 'accept')->assertSessionHasErrors('action');
    $this->actingAs($this->employer)->get($this->outgoing)->assertDontSee('Alex Rivera')->assertDontSee('diesel experience');
});

test('inactive employers cannot receive acceptance or trigger pending email', function () {
    $contact = ($this->send)();
    $this->company->forceFill(['status' => 'suspended'])->save();
    $notice = $this->candidate->inbox()->sole();
    (new DeliverNotice($notice->id))->handle();
    expect($notice->refresh()->mail_status)->toBe('skipped');
    ($this->decide)($contact, 'accept')->assertSessionHasErrors('action');
    ($this->decide)($contact, 'block')->assertSessionHas('notice');
});

test('format limits, duplicate prevention, account rate limits and delivery preferences apply across send routes', function () {
    config(['recruiting.hourly_limit' => 1, 'recruiting.daily_limit' => 2]);
    $this->candidate->forceFill(['notification_preferences' => ['employer_inquiries' => ['inbox' => true, 'mail' => false]]])->save();
    $this->actingAs($this->employer);
    foreach (['short', 'See our listing at https://example.com', 'Apply at example.com/careers', 'Please call us on 415 555 1234', 'Please reply to hire@example.com'] as $spam) {
        $this->postJson($this->store, ['introduction' => $spam] + $this->payload)->assertJsonValidationErrors('introduction');
    }
    ($this->send)();
    expect($this->candidate->inbox()->sole()->mail_status)->toBeNull();
    $this->postJson($this->store, $this->payload)->assertJsonValidationErrors('candidate');
    foreach (['second', 'third'] as $handle) {
        $copy = $this->profile->replicate();
        $copy->user_id = User::factory()->create()->assignRole('candidate')->id;
        $copy->handle = $handle;
        $copy->save();
    }
    $this->postJson(route('employer.contacts.store', 'second'), $this->payload)->assertStatus(429);
    $this->travel(61)->minutes();
    $this->postJson(route('employer.contacts.store', 'second'), $this->payload)->assertCreated();
    $this->travel(61)->minutes();
    $this->postJson(route('candidates.contact', 'third'), $this->payload)->assertStatus(429);
    $this->assertDatabaseCount('contact_requests', 2);
});

test('link-only profiles accept requests independently of discovery and can opt out while staying visible', function () {
    $this->profile->forceFill(['discoverable' => false, 'visibility' => 'public'])->save();
    $this->actingAs($this->employer)->get(route('candidates.index'))->assertDontSee($this->store);
    $this->get($this->profile->url())->assertSee($this->store);
    $contact = ($this->send)();
    $this->actingAs($this->candidate)->patch(route('candidate.profile.visibility'), ['visibility' => 'public', 'revision' => 1])->assertSessionHasNoErrors();
    expect($contact->refresh()->status)->toBe('closed');
    $this->actingAs($this->employer)->get($this->profile->url())->assertOk()->assertDontSee('data-contact-url');
    $this->postJson($this->store, $this->payload)->assertNotFound();
});

test('a newly confidential job is hidden and blocking supersedes a queued acceptance', function () {
    $job = JobListing::factory()->for($this->company)->published()->create($this->remote);
    $this->payload['job_listing_id'] = $job->id;
    $contact = ($this->send)();
    $job->forceFill(['is_confidential' => true])->save();
    $this->actingAs($this->candidate)->get($this->incoming)->assertSee('The attached job is no longer available.')->assertDontSee($job->publicUrl());
    ($this->decide)($contact, 'accept')->assertSessionHas('notice');
    $notice = $this->employer->inbox()->sole();
    ($this->decide)($contact, 'block')->assertSessionHas('notice');
    (new DeliverNotice($notice->id))->handle();
    expect($notice->refresh()->mail_status)->toBe('skipped');
    $this->actingAs($this->employer)->get($this->outgoing.'?status=closed')->assertSee('Alex Rivera')->assertDontSee($job->publicUrl());
});

test('unverified employers and owners of their own candidate profiles cannot send requests', function () {
    $this->employer->forceFill(['email_verified_at' => null])->save();
    $this->actingAs($this->employer)->postJson($this->store, $this->payload)->assertForbidden();
    $this->candidate->assignRole('employer');
    $company = Employer::factory()->active()->for($this->candidate)->create();
    $this->actingAs($this->candidate)->postJson($this->store, ['employer_id' => $company->id] + $this->payload)->assertNotFound();
    $this->assertDatabaseCount('contact_requests', 0);
});
