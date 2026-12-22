<?php

use App\Enums\LinkType;
use App\Jobs\DeliverNotice;
use App\Models\ApplicationSubmission;
use App\Models\CandidateProfile;
use App\Models\ContactRequest;
use App\Models\Employer;
use App\Models\JobListing;
use App\Models\JobOffer;
use App\Models\PipelineEntry;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Dom\HTMLDocument;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Notification::fake();
    $this->travelTo(CarbonImmutable::parse('2027-01-04 14:00:00', 'UTC'));
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->company = Employer::factory()->active()->for($this->owner)->create(['name' => 'Summit Motors']);
    $this->candidate = User::factory()->create(['name' => 'Casey Candidate'])->assignRole('candidate');
    $this->job = JobListing::factory()->published()->for($this->company)->create([
        'workplace' => 'remote', 'city' => null, 'zip_code' => null, 'state_code' => null,
        'link_type' => LinkType::OnSite, 'is_confidential' => true,
    ]);
    $this->actingAs($this->candidate)->post(route('candidate.submissions.store', $this->job), [
        'version' => $this->job->applicationVersion($this->candidate), 'experience' => 'Private work history',
        'consent' => 1, 'share_with_recruiter' => 1, 'published_at' => $this->job->published_at->timestamp,
    ])->assertSessionHasNoErrors();
    $this->entry = ApplicationSubmission::sole();
    $this->receipt = route('candidate.submissions.show', $this->entry);
    $this->applicant = route('employer.applicants.index', ['application' => $this->entry->id]);
    $this->update = route('employer.applicants.update', $this->entry);
    $this->compose = route('offers.create', ['application', $this->entry]);
    $this->list = route('offers.index');
    $this->terms = [
        'template' => 'service', 'basis' => 'flat_rate', 'amount' => '37.50',
        'location' => 'Denver, CO', 'schedule' => 'Monday to Friday, 8 AM to 5 PM',
        'benefits' => 'Paid training and tool allowance', 'message' => "Welcome to our team.\nAsk for Alex at the service desk.",
        'deadline' => '2027-01-11', 'start' => '2027-01-18', 'zone' => 'America/Denver',
    ];
    $this->preview = function ($url = null, $terms = []) {
        $response = $this->actingAs($this->owner)->post($url ?? $this->compose, ['action' => 'preview'] + $terms + $this->terms)
            ->assertOk()->assertSee('Review your offer')->assertSee('Summit Motors');

        return ['action' => 'send', 'signature' => $response->viewData('signature'), 'disclose' => '1'] + $response->viewData('fields');
    };
    $this->send = function ($url = null, $terms = []) {
        $payload = ($this->preview)($url, $terms);
        $response = $this->post($url ?? $this->compose, $payload)->assertSessionHasNoErrors();
        $letter = JobOffer::latest('id')->firstOrFail();
        $response->assertRedirect(route('offers.show', $letter));

        return $letter;
    };
});

test('the owner privately offers a Quick Apply applicant a position without requiring a public profile', function () {
    $this->actingAs($this->owner)->get($this->applicant)->assertSee($this->compose);
    $this->get($this->compose)->assertOk()->assertSee('Preview letter');
    $letter = ($this->send)();
    $url = route('offers.show', $letter);
    $this->get($this->compose)->assertRedirect($url);
    $this->get($this->applicant)->assertSee($url)->assertDontSee('Send rejection');
    $this->get($url)->assertOk()->assertSee('Withdraw offer')->assertSee('Revise offer')->assertDontSee('Accept offer');
    $this->patchJson($url, ['action' => 'accept'])->assertForbidden();
    $this->postJson($this->update, ['template' => 'rejection', 'status' => $this->entry->status()])->assertJsonValidationErrors('status');

    expect($letter->getRawOriginal('terms'))->not->toContain('tool allowance', 'Summit Motors', '37.50')
        ->and($letter->toArray())->not->toHaveKey('terms')
        ->and($letter->expires_at->toDateTimeString())->toBe('2027-01-12 07:00:00');
    $notice = $this->candidate->notifications()->where('topic', 'job_offers')->sole();
    expect(json_encode($notice->data))->not->toContain('37.50', 'Summit Motors', 'Casey Candidate', 'tool allowance');
    (new DeliverNotice($notice->id))->handle();
    expect($notice->refresh()->mail_status)->toBe('sent');

    $this->actingAs($this->candidate)->get($this->receipt)->assertSee($url);
    $this->get($this->list.'?view=pending')->assertOk()->assertSee($url);
    $this->get($url)->assertOk()->assertHeader('Referrer-Policy', 'no-referrer')
        ->assertHeader('Cache-Control', 'no-store, private')->assertSee('$37.50 per flat-rate hour')->assertSee('Paid training')
        ->assertSee('Accept offer')->assertSee('Decline offer')->assertDontSee('Revise offer');
    $this->patchJson($url, ['action' => 'withdraw'])->assertForbidden();
    $this->patchJson($url, ['action' => 'accept'])->assertRedirect($url);
    $this->patchJson($url, ['action' => 'decline'])->assertJsonValidationErrors('offer');
    $this->get($this->list.'?view=pending')->assertDontSee($url);
    expect($letter->refresh()->state())->toBe('accepted')->and($letter->resolved_at)->not->toBeNull()
        ->and($this->owner->notifications()->where('topic', 'job_offers')->sole()->data['title'])->toBe('Job offer accepted');
    $this->assertDatabaseCount('candidate_profiles', 0);
    $this->assertDatabaseCount('pipeline_entries', 0);
    $this->actingAs($this->owner)->get($url)->assertSee('Accepted')->assertDontSee('Revise offer');
    $this->postJson($this->update, ['template' => 'rejection', 'status' => $this->entry->refresh()->status()])->assertJsonValidationErrors('status');
});

test('revisions preserve old terms, invalidate stale decisions and suppress superseded notices', function () {
    $first = ($this->send)();
    $notice = $this->candidate->notifications()->where('topic', 'job_offers')->sole();
    $revise = route('offers.create', ['revision', $first]);
    $this->get($revise)->assertOk()->assertSee('37.50');
    $second = ($this->send)($revise, ['amount' => '40']);
    expect($first->refresh()->state())->toBe('revised')->and($second->revision)->toBe(2);
    (new DeliverNotice($notice->id))->handle();
    expect($notice->refresh()->mail_status)->toBe('skipped');
    $this->actingAs($this->candidate)->get(route('offers.show', $first))->assertSee('$37.50')->assertDontSee('Accept offer');
    $this->patchJson(route('offers.show', $first), ['action' => 'accept'])->assertJsonValidationErrors('offer');
    $this->get(route('offers.show', $second))->assertSee('$40.00')->assertSee('Version 1')->assertSee('Version 2');
    $this->patchJson(route('offers.show', $second), ['action' => 'decline'])->assertRedirect();
    $this->actingAs($this->owner)->patchJson(route('offers.show', $second), ['action' => 'withdraw'])->assertJsonValidationErrors('offer');
    expect($second->refresh()->state())->toBe('declined');
});

test('confidential offers require explicit disclosure, an unchanged preview and a single send', function () {
    $input = ($this->preview)();
    $this->assertDatabaseCount('job_offers', 0);
    $this->postJson($this->compose, ['disclose' => 0] + $input)->assertJsonValidationErrors('disclose');
    $this->postJson($this->compose, ['amount' => '10'] + $input)->assertJsonValidationErrors('offer');
    $this->post($this->compose, ['action' => 'edit'] + $input)->assertOk()->assertSee('37.50');
    $this->postJson($this->compose, $input)->assertRedirect();
    $this->postJson($this->compose, $input)->assertJsonValidationErrors('offer');
    $this->assertDatabaseCount('job_offers', 1);
});

test('the last local minute is open, midnight expires the offer and a withdrawal invalidates a pending revision', function () {
    $first = ($this->send)();
    $old = route('offers.show', $first);
    $notice = $this->candidate->notifications()->where('topic', 'job_offers')->sole();
    $this->travelTo($first->expires_at->subSecond());
    $this->actingAs($this->candidate)->get($old)->assertSee('Accept offer');
    $this->travelTo($first->expires_at);
    $this->get($old)->assertSee('Expired')->assertDontSee('Accept offer');
    $this->get($this->list.'?view=pending')->assertDontSee($old);
    $this->patchJson($old, ['action' => 'accept'])->assertJsonValidationErrors('offer');
    (new DeliverNotice($notice->id))->handle();
    expect($notice->refresh()->mail_status)->toBe('skipped');

    $second = ($this->send)(route('offers.create', ['revision', $first]), ['deadline' => '2027-01-15']);
    $revise = route('offers.create', ['revision', $second]);
    $stale = ($this->preview)($revise, ['deadline' => '2027-01-16']);
    $this->patch(route('offers.show', $second), ['action' => 'withdraw'])->assertRedirect();
    $this->postJson($revise, $stale)->assertJsonValidationErrors('offer');
    expect($first->refresh()->state())->toBe('expired')->and($second->refresh()->state())->toBe('withdrawn');
    $this->actingAs($this->candidate)->patchJson(route('offers.show', $second), ['action' => 'accept'])->assertJsonValidationErrors('offer');
    $this->assertDatabaseCount('job_offers', 2);
});

test('recruiter consent and application access never grant access to offers', function () {
    $letter = ($this->send)();
    $url = route('offers.show', $letter);
    $recruiter = User::factory()->create()->assignRole('employer');
    $this->company->hiringMembers()->forceCreate(['owner_id' => $this->owner->id, 'user_id' => $recruiter->id,
        'role' => 'recruiter', 'accepted_at' => now(), 'expires_at' => now()->addDay()]);
    $this->post(route('employer.applicants.pipeline', $this->entry), ['revision' => 0, 'stage' => 'interested', 'assigned_to' => $recruiter->id])->assertSessionHasNoErrors();
    $this->actingAs($recruiter)->get($this->applicant)->assertSee('Private work history')->assertDontSee($url)->assertDontSee($this->compose);
    $this->get($this->compose)->assertNotFound();
    $this->get(route('offers.create', ['revision', $letter]))->assertNotFound();
    $this->get(route('offers.create', ['pipeline', PipelineEntry::sole()]))->assertNotFound();
    foreach ([$recruiter, User::factory()->create()->assignRole('candidate')] as $other) {
        $this->actingAs($other)->get($this->list)->assertOk()->assertDontSee($url);
        $this->get($url)->assertNotFound();
        $this->patchJson($url, ['action' => 'accept'])->assertNotFound();
    }
    $notice = $this->candidate->notifications()->where('topic', 'job_offers')->sole();
    $this->actingAs($this->candidate)->patch(route('candidate.submissions.withdraw', $this->entry))->assertSessionHasNoErrors();
    $this->get($url)->assertNotFound();
    $this->actingAs($this->owner)->get($url)->assertNotFound();
    (new DeliverNotice($notice->id))->handle();
    expect($letter->refresh()->state())->toBe('withdrawn')->and($notice->refresh()->mail_status)->toBe('skipped');
});

test('a pipeline offer requires an accepted connection and respects subsequent blocking', function () {
    $profile = CandidateProfile::forceCreate(['user_id' => $this->candidate->id, 'handle' => 'sam-hill',
        'display_name' => 'Sam Hill', 'headline' => 'Mechanic', 'skills' => 'Diesel', 'visibility' => 'employers', 'intro' => 'Experienced mechanic']);
    $job = JobListing::factory()->published()->for($this->company)->create([
        'workplace' => 'remote', 'city' => null, 'zip_code' => null, 'state_code' => null, 'is_confidential' => false,
    ]);
    $card = PipelineEntry::forceCreate(['job_listing_id' => $job->id, 'employer_id' => $this->company->id,
        'user_id' => $this->owner->id, 'candidate_profile_id' => $profile->id, 'stage' => 'interested']);
    $compose = route('offers.create', ['pipeline', $card]);
    $this->actingAs($this->owner)->get($compose)->assertNotFound();
    $contact = ContactRequest::forceCreate(['candidate_profile_id' => $profile->id, 'employer_id' => $this->company->id,
        'sender_id' => $this->owner->id, 'status' => 'accepted', 'responded_at' => now(), 'introduction' => 'Introduction']);
    $this->get(route('employer.pipeline.show', $card))->assertOk()->assertSee($compose);
    $this->get($compose)->assertOk()->assertSee('Sam Hill');
    $input = ($this->preview)($compose, ['basis' => 'commission', 'amount' => null, 'pay_details' => '10% of gross profit']);
    unset($input['disclose']);
    $this->post($compose, $input)->assertSessionHasNoErrors()->assertRedirect();
    $letter = JobOffer::sole();
    $url = route('offers.show', $letter);
    expect($letter->contact_request_id)->toBe($contact->id)->and($card->refresh()->stage->value)->toBe('interested');
    $this->actingAs($this->candidate)->get($url)->assertOk()->assertSee('Commission only')->assertSee('10% of gross profit');
    $contact->forceFill(['status' => 'blocked'])->save();
    $this->get($url)->assertNotFound();
    $this->actingAs($this->owner)->get($url)->assertNotFound();
    $notice = $this->candidate->notifications()->where('topic', 'job_offers')->sole();
    (new DeliverNotice($notice->id))->handle();
    expect($notice->refresh()->mail_status)->toBe('skipped');
});

test('invalid dates, compensation and templates cannot be previewed', function () {
    $this->actingAs($this->owner);
    foreach ([
        ['zone' => 'invalid'], ['template' => 'other'], ['amount' => '0'], ['amount' => '34.222'],
        ['deadline' => '2027-01-03'], ['start' => '2027-01-11'], ['basis' => 'base_plus_commission', 'pay_details' => ''],
    ] as $invalid) {
        $this->postJson($this->compose, ['action' => 'preview'] + $invalid + $this->terms)->assertJsonValidationErrors(array_key_last($invalid));
    }
    $this->assertDatabaseCount('job_offers', 0);
});

test('the rendered confirmation form preserves multiline and escaped terms and binds the company name', function () {
    $response = $this->actingAs($this->owner)->post($this->compose, [
        'action' => 'preview', 'message' => "<strong>Welcome</strong>\r\nTools & training", 'pay_details' => '',
    ] + $this->terms)->assertOk()->assertDontSee('<strong>Welcome</strong>', false);
    $document = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR);
    $payload = [];
    foreach ($document->querySelector('form:has(input[name="signature"])')->querySelectorAll('input[name]') as $field) {
        $payload[$field->getAttribute('name')] = $field->getAttribute('value');
    }
    $this->company->forceFill(['name' => 'Another company'])->save();
    $this->postJson($this->compose, $payload)->assertJsonValidationErrors('offer');
    $this->company->forceFill(['name' => 'Summit Motors'])->save();
    $this->post($this->compose, $payload)->assertSessionHasNoErrors()->assertRedirect();
    expect(JobOffer::sole()->terms['fields']['message'])->toBe("<strong>Welcome</strong>\nTools & training");
});

test('old invitation replies and stale revision links cannot override a hiring decision', function () {
    $this->actingAs($this->owner)->post($this->update, ['template' => 'video', 'status' => 'Submitted'])->assertSessionHasNoErrors();
    $letter = ($this->send)();
    $url = route('offers.show', $letter);
    $this->actingAs($this->candidate)->patchJson(route('candidate.submissions.reply', $this->entry), ['reply' => 'interested'])
        ->assertJsonValidationErrors('reply');
    $this->patch($url, ['action' => 'accept'])->assertRedirect();
    $this->actingAs($this->owner)->get(route('offers.create', ['revision', $letter]))->assertRedirect($url);
    expect($this->entry->refresh()->replied_at)->toBeNull();
});
