<?php

use App\Enums\LinkType;
use App\Jobs\DeliverNotice;
use App\Models\ApplicationSubmission;
use App\Models\CandidateProfile;
use App\Models\ContactRequest;
use App\Models\Employer;
use App\Models\Interview;
use App\Models\JobListing;
use App\Models\JobOffer;
use App\Models\OfferComparisonItem;
use App\Models\PipelineEntry;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Dom\HTMLDocument;
use Illuminate\Support\Facades\DB;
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
    $this->accept = function ($letter) {
        $this->actingAs($this->candidate)->patch(route('offers.show', $letter), ['action' => 'accept'])->assertSessionHasNoErrors();
        $this->actingAs($this->owner);
    };
    $this->confirmation = function ($letter) {
        $page = $this->get(route('offers.show', $letter))->assertOk()->assertSee('Confirm hire');

        return ['review' => $page->viewData('review')['signature'], 'audience' => $page->viewData('review')['audience'], 'confirm' => 1];
    };
    $this->otherApplicant = function (array $extra = []) {
        $user = User::factory()->create()->assignRole('candidate');

        return ApplicationSubmission::forceCreate($extra + [
            'job_listing_id' => $this->job->id, 'owner_id' => $this->owner->id, 'user_id' => $user->id,
            'job_title' => $this->job->title, 'company_name' => 'Confidential', 'applicant' => ['name' => $user->name, 'email' => $user->email],
        ]);
    };
});

test('confirming a hire opens one private workspace and moves the next step between participants', function () {
    $letter = ($this->send)();
    $page = route('hires.show', $letter);
    $list = route('hires.index');
    ($this->accept)($letter);
    $this->get($page)->assertNotFound();
    $this->get($list)->assertOk()->assertSee('No confirmed hires yet');
    $confirmation = ($this->confirmation)($letter);
    $this->post(route('offers.hire', $letter), ['close' => 1] + $confirmation)->assertSessionHasNoErrors();
    $this->postJson(route('offers.hire', $letter), $confirmation)->assertJsonValidationErrors('offer');
    $this->assertDatabaseCount('new_hires', 1);
    $this->get(route('offers.show', $letter))->assertSee($page);
    $this->get($list.'?view=action')->assertOk()->assertSee($page)->assertSee('Casey Candidate');
    $this->get($page)->assertOk()->assertSee('1 of 3 steps complete')->assertSee('Denver, CO')->assertDontSee('Paid training');
    $this->actingAs($this->candidate)->get($list.'?view=waiting')->assertOk()->assertSee($page);
    $this->get($page)->assertOk()->assertDontSee('Confirm start details')->assertDontSee('name="contact"', false);
    $this->patchJson($page, ['version' => 1, 'action' => 'confirm'])->assertConflict();

    $plan = ['start' => '2027-01-19', 'location' => '2400 Service Drive', 'contact' => 'Jordan Smith',
        'email' => 'jordan@example.com', 'phone' => '(303) 555-0108', 'action' => 'share', 'version' => 1];
    $this->patchJson($page, $plan)->assertJsonValidationErrors('action');
    $this->actingAs($this->owner)->patchJson($page, ['phone' => null, 'email' => null] + $plan)->assertJsonValidationErrors('email');
    $this->patch($page, $plan)->assertRedirect($page)->assertSessionHasNoErrors();
    $row = DB::table('new_hires')->sole();
    expect($row->details)->not->toContain('2400 Service Drive', 'jordan@example.com');
    $this->get($list.'?view=waiting')->assertSee($page);
    $notice = $this->candidate->notifications()->get()->firstWhere('data.route', 'hires.show');
    expect(json_encode($notice->data))->not->toContain('2400 Service Drive', 'Jordan Smith');
    $this->actingAs($this->candidate)->get($list.'?view=action')->assertSee($page);
    $this->get($page)->assertOk()->assertSee('2 of 3 steps complete')->assertSee('2400 Service Drive')
        ->assertSee('jordan@example.com')->assertSee('Confirm start details');
    $this->patch($page, ['version' => 2, 'action' => 'correct', 'correction' => 'location'])->assertSessionHasNoErrors();
    (new DeliverNotice($notice->id))->handle();
    expect($notice->refresh()->mail_status)->toBe('skipped');
    $this->actingAs($this->owner)->get($page)->assertSee('Reporting location needs review');
    $this->get($list.'?view=action')->assertSee($page);
    $this->patch($page, ['version' => 3, 'location' => 'North entrance'] + $plan)->assertSessionHasNoErrors();
    $this->actingAs($this->candidate)->patch($page, ['version' => 2, 'action' => 'confirm'])->assertSessionHasErrors('version');
    $this->patch($page, ['version' => 4, 'action' => 'confirm'])->assertSessionHasNoErrors();
    $this->get($list.'?view=ready')->assertOk()->assertSee($page);
    $this->get($page)->assertOk()->assertSee('3 of 3 steps complete')->assertSee('North entrance');
    $this->actingAs($this->owner)->patch($page, ['version' => 5, 'location' => 'North entrance'] + $plan)->assertSessionHasErrors('details');
    $this->patch($page, ['version' => 5] + $plan)->assertSessionHasNoErrors();
    $this->get($page)->assertOk()->assertSee('Waiting for candidate review');
    expect($letter->refresh()->terms['fields']['start'])->toBe('2027-01-18');
});

test('only current offer participants can access start details and role checks survive direct requests', function () {
    $letter = ($this->send)();
    ($this->accept)($letter);
    $this->post(route('offers.hire', $letter), ($this->confirmation)($letter))->assertSessionHasNoErrors();
    $url = route('hires.show', $letter);
    $this->patchJson($url, ['version' => 1, 'action' => 'confirm'])->assertJsonValidationErrors('action');
    $this->patch($url, ['version' => 1, 'action' => 'share', 'start' => '2027-01-20', 'location' => 'Remote',
        'contact' => 'Service lead', 'phone' => '303-555-0123'])->assertSessionHasNoErrors();
    $recruiter = User::factory()->create()->assignRole('employer');
    $this->company->hiringMembers()->forceCreate(['owner_id' => $this->owner->id, 'user_id' => $recruiter->id,
        'role' => 'recruiter', 'accepted_at' => now(), 'expires_at' => now()->addDay()]);
    foreach ([$recruiter, User::factory()->create()->assignRole('candidate')] as $other) {
        $this->actingAs($other)->get(route('hires.index'))->assertOk()->assertDontSee('Summit Motors');
        $this->get($url)->assertNotFound();
        $this->patchJson($url, ['version' => 2, 'action' => 'confirm'])->assertNotFound();
    }
    $this->company->forceFill(['status' => 'suspended'])->save();
    $this->actingAs($this->candidate)->get($url)->assertNotFound();
    $this->actingAs($this->owner)->get($url)->assertNotFound();
    $this->assertDatabaseHas('new_hires', ['stage' => 'review', 'version' => 2]);
});

test('recruiting timeline shows the offer response and a single confirmed hire without letter terms', function () {
    $letter = ($this->send)();
    ($this->accept)($letter);
    $this->post(route('offers.hire', $letter), ($this->confirmation)($letter))->assertSessionHasNoErrors()->assertRedirect();
    $result = $this->get(route('employer.applicants.record', $this->entry).'?tab=activity&type=decisions')->assertOk()
        ->assertSeeInOrder(['Hire confirmed', 'Offer accepted', 'Job offer sent'])->assertDontSee('Paid training and tool allowance');
    expect($result->viewData('timeline')['events']->getCollection()->where('title', 'Hire confirmed'))->toHaveCount(1);
});

test('guided workflow keeps offer previews private and never hires on acceptance', function () {
    $this->actingAs($this->owner)->post(route('employer.applicants.pipeline', $this->entry), [
        'revision' => 0, 'stage' => 'interviewing', 'assigned_to' => null,
    ])->assertSessionHasNoErrors();
    $card = PipelineEntry::sole();
    $card->forceFill(['auto_advance' => true])->save();
    ($this->preview)();
    expect($card->refresh()->stage->value)->toBe('interviewing');
    $offer = ($this->send)();
    expect($card->refresh()->stage->value)->toBe('offer');
    $this->get(route('employer.pipeline.record', $card))->assertSee('Await the offer response');
    ($this->accept)($offer);
    expect($card->refresh()->stage->value)->toBe('offer')->and($this->entry->refresh()->hired_at)->toBeNull();
    $this->get(route('employer.pipeline.record', $card))->assertSee('Complete hiring');
});

test('candidate record offers the current hiring action without exposing terms', function () {
    $offer = ($this->send)();
    $record = route('employer.applicants.record', $this->entry);
    $this->get($record)->assertOk()->assertSee('Offer 1 · Pending')->assertSee(route('offers.show', $offer))
        ->assertDontSee('Prepare job offer')->assertDontSee('Invite to interview')->assertDontSee('Paid training and tool allowance');
    ($this->accept)($offer);
    $this->get($record)->assertOk()->assertSee('Complete hiring')->assertSee('Offer 1 · Accepted');
});

test('private comparisons pin only authorized live versions and cannot change or respond to a letter', function () {
    $letter = ($this->send)();
    $before = $this->owner->notifications()->count();
    $add = route('offers.compare.letter');
    $board = route('offers.compare');
    $this->postJson($add, ['offer_id' => $letter->id])->assertForbidden();
    $this->actingAs(User::factory()->create()->assignRole('candidate'))->postJson($add, ['offer_id' => $letter->id])->assertNotFound();
    $this->actingAs($this->candidate)->get(route('offers.show', $letter))->assertSee('Add to comparison');
    $this->get($board)->assertSee('Summit Motors');
    $this->postJson($add, ['offer_id' => $letter->id])->assertRedirect($board);
    $this->postJson($add, ['offer_id' => $letter->id])->assertRedirect($board);
    $item = OfferComparisonItem::sole();
    $edit = route('offers.compare.update', $item);
    $this->get(route('offers.compare.edit', $item))->assertOk()->assertSee('Paid training')->assertDontSee('name="amount"', false);
    $this->get($board)->assertOk()->assertSee('Enter flagged hours')->assertSee('Paid training');
    $details = ['revision' => 1, 'weeks' => 50, 'hours' => 40, 'days' => 0, 'flagged' => 45,
        'basis' => 'annual', 'amount' => 100, 'company' => 'Fake', 'notes' => 'Private thoughts'];
    $this->patchJson($edit, $details)->assertRedirect($board);
    $this->get($board)->assertSee('$84,375')->assertSee('Private thoughts')->assertDontSee('Fake');
    expect($item->refresh()->details)->not->toHaveKeys(['company', 'amount', 'basis'])
        ->and($letter->refresh()->state())->toBe('pending')->and($letter->terms['fields']['amount'])->toBe('37.50')
        ->and($this->owner->notifications()->count())->toBe($before);
    $this->actingAs($this->owner)->get(route('offers.show', $letter))->assertDontSee('Private thoughts');
    $new = ($this->send)(route('offers.create', ['revision', $letter]), ['amount' => '40']);
    $this->actingAs($this->candidate)->get($board)->assertSee('Offer unavailable')->assertDontSee('Private thoughts')->assertDontSee('$84,375');
    $this->patchJson($edit, ['revision' => 2] + $details)->assertNotFound();
    $this->postJson($add, ['offer_id' => $letter->id])->assertNotFound();
    $this->deleteJson($edit, ['revision' => 2])->assertRedirect($board);
    $this->postJson($add, ['offer_id' => $new->id])->assertRedirect($board);
    $this->actingAs($this->owner)->patchJson(route('offers.respond', $new), ['action' => 'withdraw'])->assertRedirect();
    $this->actingAs($this->candidate)->get($board)->assertSee('Offer unavailable')->assertDontSee('Summit Motors');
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
    $this->actingAs($this->candidate)->get($this->receipt)->assertOk()
        ->assertSeeInOrder(['Offer declined', 'Revised job offer', 'Job offer received'])
        ->assertDontSee('$37.50')->assertDontSee('$40.00')->assertDontSee('tool allowance');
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
    $notice = $this->candidate->notifications()->where('topic', 'job_offers')->sole();
    ($this->accept)($letter);
    $this->post(route('offers.hire', $letter), ($this->confirmation)($letter))->assertSessionHasNoErrors();
    $workspace = route('hires.show', $letter);
    $this->get($workspace)->assertOk()->assertSee('Sam Hill');
    $this->actingAs($this->candidate)->get($workspace)->assertOk();
    $contact->forceFill(['status' => 'blocked'])->save();
    $this->get($url)->assertNotFound();
    $this->get($workspace)->assertNotFound();
    $this->actingAs($this->owner)->get($url)->assertNotFound();
    $this->get($workspace)->assertNotFound();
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

test('only the owner can confirm a current accepted offer once and the default keeps the position and other applications open', function () {
    $other = ($this->otherApplicant)();
    $letter = ($this->send)();
    $hire = route('offers.hire', $letter);
    $this->get(route('offers.show', $letter))->assertDontSee('Confirm hire');
    $this->postJson($hire, ['confirm' => 1, 'review' => str_repeat('a', 64)])->assertJsonValidationErrors('offer');
    ($this->accept)($letter);
    $input = ($this->confirmation)($letter);
    $this->get($this->list.'?view=accepted')->assertOk()->assertSee(route('offers.show', $letter));
    ($this->otherApplicant)();
    $this->postJson($hire, ['confirm' => 0] + $input)->assertJsonValidationErrors('confirm');
    $this->actingAs($this->candidate)->postJson($hire, $input)->assertForbidden();
    $this->actingAs(User::factory()->create()->assignRole('employer'))->postJson($hire, $input)->assertNotFound();
    $this->travel(2)->days();
    $this->actingAs($this->owner)->post($hire, $input)->assertSessionHasNoErrors()->assertRedirect(route('offers.show', $letter));
    $card = PipelineEntry::sole();
    expect($letter->refresh()->state())->toBe('hired')->and($letter->status)->toBe('accepted')
        ->and($letter->pipeline_entry_id)->toBe($card->id)->and($card->stage->value)->toBe('hired')
        ->and($this->entry->refresh()->status())->toBe('Hired')->and($this->job->refresh()->status->value)->toBe('published')
        ->and($other->refresh()->rejected_at)->toBeNull()->and($other->candidate->notifications()->count())->toBe(0);
    $this->get($this->list.'?view=accepted')->assertOk()->assertDontSee(route('offers.show', $letter));
    $this->get($this->list.'?view=hired')->assertOk()->assertSee(route('offers.show', $letter));
    $this->get($this->applicant)->assertOk()->assertSee('View hire');
    $this->get(route('employer.pipeline.index'))->assertOk()->assertSee('Hired');
    $this->postJson($hire, $input)->assertJsonValidationErrors('offer');
    $this->patchJson(route('employer.pipeline.update', $card), ['revision' => $card->revision, 'stage' => 'rejected'])->assertJsonValidationErrors('entry');
    $this->deleteJson(route('employer.pipeline.remove', $card), ['revision' => $card->revision])->assertJsonValidationErrors('entry');
    $this->actingAs($this->candidate)->get($this->receipt)->assertOk()->assertSee('Hired');
    $this->get(route('offers.show', $letter))->assertSee('Hire confirmed')->assertDontSee('Confirm hire')->assertDontSee('other applications');
    $notice = $this->candidate->notifications()->where('topic', 'job_offers')->latest('created_at')->firstOrFail();
    expect($notice->data['title'])->toBe('Hire confirmed');
    (new DeliverNotice($notice->id))->handle();
    expect($notice->refresh()->mail_status)->toBe('sent');
});

test('confirmed closure only sends decisions to the reviewed eligible applicants and preserves pipeline history', function () {
    $selected = ($this->otherApplicant)();
    $withdrawn = ($this->otherApplicant)(['withdrawn_at' => now()]);
    $rejected = ($this->otherApplicant)(['rejected_at' => now()]);
    $interviewing = ($this->otherApplicant)();
    Interview::forceCreate(['job_listing_id' => $this->job->id, 'application_submission_id' => $interviewing->id,
        'timezone' => 'America/Denver', 'duration' => 45, 'format' => 'phone', 'location' => 'Private', 'slots' => [],
        'active_until' => now()->addDay(), 'status' => 'proposed']);
    $pending = ($this->otherApplicant)();
    ($this->send)(route('offers.create', ['application', $pending]));
    $accepted = ($this->otherApplicant)();
    $another = ($this->send)(route('offers.create', ['application', $accepted]));
    $this->actingAs($accepted->candidate)->patch(route('offers.show', $another), ['action' => 'accept'])->assertSessionHasNoErrors();
    $letter = ($this->send)();
    ($this->accept)($letter);
    foreach ([$selected, $this->entry] as $submission) {
        $this->post(route('employer.applicants.pipeline', $submission), ['revision' => 0, 'stage' => 'interested', 'assigned_to' => null])->assertSessionHasNoErrors();
        $submission->pipelineEntry->forceFill(['follow_up_on' => now()->addDay()])->save();
    }
    $this->get(route('offers.show', $letter))->assertSee('Notify 1 other applicant')->assertSee('Close this listing');
    $input = ($this->confirmation)($letter);
    $this->post(route('offers.hire', $letter), $input + ['close' => 1, 'notify' => 1])->assertSessionHasNoErrors()->assertRedirect();
    expect($letter->refresh()->closed_listing)->toBeTrue()->and($letter->other_decisions)->toBe(1)
        ->and($this->job->refresh()->status->value)->toBe('archived')
        ->and(JobListing::visible()->whereKey($this->job)->exists())->toBeFalse()
        ->and($this->entry->pipelineEntry->refresh()->stage->value)->toBe('hired')
        ->and($this->entry->pipelineEntry->activities()->where('stage', 'hired')->sole()->previous_stage->value)->toBe('interested')
        ->and($selected->pipelineEntry->refresh()->stage->value)->toBe('rejected')
        ->and(PipelineEntry::whereNotNull('follow_up_on')->count())->toBe(0)
        ->and($selected->refresh()->status())->toBe('Not selected');
    $notice = $selected->candidate->notifications()->sole();
    expect($notice->data['context']['event'])->toBe('rejected')
        ->and(json_encode($notice->data))->not->toContain('Summit Motors', 'Casey Candidate', '37.50');
    foreach ([$pending, $accepted, $interviewing, $withdrawn] as $untouched) {
        expect($untouched->refresh()->rejected_at)->toBeNull();
    }
    expect($rejected->candidate->notifications()->count())->toBe(0);
});

test('a replaced recipient or lost close permission rolls back the entire hire', function () {
    $other = ($this->otherApplicant)();
    $letter = ($this->send)();
    ($this->accept)($letter);
    $hire = route('offers.hire', $letter);
    $input = ($this->confirmation)($letter);
    $this->postJson($hire, ['notify' => true, 'confirm' => true, 'review' => $input['review']])->assertJsonValidationErrors('audience');
    $other->forceFill(['withdrawn_at' => now()])->save();
    $replacement = ($this->otherApplicant)();
    $this->postJson($hire, $input + ['close' => 1, 'notify' => 1])->assertJsonValidationErrors('review');
    $this->owner->roles()->first()->revokePermissionTo('jobs.own.unpublish');
    $this->actingAs($this->owner->fresh());
    $this->get(route('offers.show', $letter))->assertDontSee('Close this listing');
    $this->postJson($hire, ($this->confirmation)($letter) + ['close' => 1])->assertForbidden();
    expect($letter->refresh()->hired_at)->toBeNull()->and($this->job->refresh()->status->value)->toBe('published')
        ->and($replacement->refresh()->rejected_at)->toBeNull();
    $this->assertDatabaseCount('pipeline_entries', 0);
});

test('hiring outcomes count each person and position once without sharing private offer metrics with a recruiter', function () {
    $other = ($this->otherApplicant)();
    $withoutInterview = ($this->otherApplicant)();
    foreach ([$this->entry, $this->entry, $other] as $index => $submission) {
        Interview::forceCreate(['job_listing_id' => $this->job->id, 'application_submission_id' => $submission->id,
            'timezone' => 'America/Denver', 'duration' => 45, 'format' => 'phone', 'location' => 'Private', 'slots' => [],
            'starts_at' => now()->subHours(6 - $index), 'active_until' => now()->subHours(5 - $index),
            'attendance' => 'completed', 'status' => 'confirmed']);
    }
    $first = ($this->send)();
    $second = ($this->send)(route('offers.create', ['revision', $first]), ['amount' => '42']);
    ($this->send)(route('offers.create', ['application', $withoutInterview]));
    ($this->accept)($second);
    $this->travel(3)->days();
    $this->post(route('offers.hire', $second), ($this->confirmation)($second) + ['notify' => 1])->assertSessionHasNoErrors();
    $url = route('employer.analytics.recruiting', ['listing' => $this->job->id, 'days' => 7]);
    $page = $this->get($url)->assertOk()->assertSee('Hiring outcomes')->assertSee('3 days')->assertSee('50%')
        ->assertDontSee('Casey Candidate')->assertDontSee('37.50')->assertDontSee('tool allowance');
    expect($page->viewData('hiring'))->toMatchArray(['sent' => 2, 'accepted' => 1, 'interviewed' => 2, 'offered' => 1, 'hires' => 1, 'seconds' => 259200]);
    $this->travel(4)->days();
    expect($this->get($url)->assertOk()->viewData('hiring'))->toMatchArray(['sent' => 0, 'interviewed' => 0, 'hires' => 1]);
    $recruiter = User::factory()->create()->assignRole('employer');
    $this->company->hiringMembers()->forceCreate(['owner_id' => $this->owner->id, 'user_id' => $recruiter->id,
        'role' => 'recruiter', 'accepted_at' => now(), 'expires_at' => now()->addDay()]);
    $report = $this->actingAs($recruiter)->get($url)->assertOk()->assertDontSee('Hiring outcomes');
    expect($report->viewData('hiring')['hires'])->toBe(0);
});

test('a sourced hire uses the existing card and its date without requiring Quick Apply', function () {
    $profile = CandidateProfile::forceCreate(['user_id' => $this->candidate->id, 'handle' => 'sam-hill',
        'display_name' => 'Sam Hill', 'headline' => 'Mechanic', 'skills' => 'Diesel', 'visibility' => 'employers', 'intro' => 'Experienced mechanic']);
    $job = JobListing::factory()->published()->for($this->company)->create([
        'workplace' => 'remote', 'city' => null, 'zip_code' => null, 'state_code' => null,
    ]);
    $card = PipelineEntry::forceCreate(['job_listing_id' => $job->id, 'employer_id' => $this->company->id,
        'user_id' => $this->owner->id, 'candidate_profile_id' => $profile->id, 'stage' => 'interested', 'created_at' => now()->subDays(4)]);
    $contact = ContactRequest::forceCreate(['candidate_profile_id' => $profile->id, 'employer_id' => $this->company->id,
        'sender_id' => $this->owner->id, 'status' => 'accepted', 'responded_at' => now(), 'introduction' => 'Introduction']);
    Interview::forceCreate(['job_listing_id' => $job->id, 'pipeline_entry_id' => $card->id, 'contact_request_id' => $contact->id,
        'timezone' => 'America/Denver', 'duration' => 45, 'format' => 'phone', 'location' => 'Private', 'slots' => [],
        'starts_at' => now()->subHours(2), 'active_until' => now()->subHour(), 'attendance' => 'completed', 'status' => 'confirmed']);
    $letter = ($this->send)(route('offers.create', ['pipeline', $card]));
    ($this->accept)($letter);
    $this->post(route('offers.hire', $letter), ($this->confirmation)($letter) + ['close' => 1])->assertSessionHasNoErrors();
    expect($letter->refresh()->pipeline_entry_id)->toBe($card->id)->and($card->refresh()->stage->value)->toBe('hired')
        ->and($card->application_submission_id)->toBeNull()->and($this->entry->refresh()->hired_at)->toBeNull();
    $url = route('employer.analytics.recruiting', ['listing' => $job->id]);
    expect($this->get($url)->assertOk()->viewData('hiring'))->toMatchArray(['sent' => 1, 'accepted' => 1, 'interviewed' => 1, 'offered' => 1, 'hires' => 1, 'seconds' => 345600]);
    $this->get(route('employer.pipeline.show', $card))->assertOk()->assertDontSee('Remove from position');
    $this->assertDatabaseCount('pipeline_entries', 1);
});
