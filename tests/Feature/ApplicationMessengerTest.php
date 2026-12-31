<?php

use App\Enums\LinkType;
use App\Jobs\DeliverNotice;
use App\Models\ApplicationCommunication;
use App\Models\ApplicationResponseTemplate;
use App\Models\ApplicationSubmission;
use App\Models\Employer;
use App\Models\JobListing;
use App\Models\JobOffer;
use App\Models\PipelineEntry;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Notification::fake();
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->actingAs($this->owner);
    $this->company = Employer::factory()->active()->for($this->owner)->create(['name' => 'Private dealership']);
    $this->job = JobListing::factory()->published()->for($this->company)->create([
        'workplace' => 'remote', 'city' => null, 'zip_code' => null, 'state_code' => null, 'link_type' => LinkType::OnSite,
    ]);
    $this->apply = function (string $name) {
        $user = User::factory()->create()->assignRole('candidate');

        return ApplicationSubmission::forceCreate([
            'job_listing_id' => $this->job->id, 'owner_id' => $this->owner->id, 'user_id' => $user->id,
            'job_title' => 'Service Advisor', 'company_name' => 'Confidential', 'applicant' => ['name' => $name, 'email' => $user->email],
        ]);
    };
    $this->entry = ($this->apply)('Casey Stone');
    $this->inbox = route('employer.applicants.index');
    $this->receipt = route('candidate.submissions.show', $this->entry);
    $this->preview = route('employer.applicants.preview');
    $this->send = route('employer.applicants.send');
    $this->draft = ['applications' => [$this->entry->id], 'kind' => 'consideration',
        'communication_body' => 'Hello {name}, we are reviewing your application for {job} at {company}.'];
    $this->review = function (array $changes = []) {
        $response = $this->post($this->preview, $changes + $this->draft)->assertOk();

        return ['communication_preview' => $response->viewData('preview'), 'confirmed' => 1];
    };
});

test('guided workflow waits for a requested answer and does not advance on preview', function () {
    $this->post(route('employer.applicants.pipeline', $this->entry), [
        'revision' => 0, 'stage' => 'shortlisted', 'assigned_to' => null,
    ])->assertSessionHasNoErrors();
    $card = PipelineEntry::sole();
    $card->forceFill(['auto_advance' => true])->save();
    $payload = ($this->review)(['kind' => 'question', 'communication_body' => 'Can you share your availability?']);
    expect($card->refresh()->stage->value)->toBe('shortlisted');
    $this->post($this->send, $payload)->assertSessionHasNoErrors();
    expect($card->refresh()->stage->value)->toBe('contacted');
    $this->get(route('employer.applicants.record', $this->entry))->assertSee('Waiting for candidate information')
        ->assertDontSee('Invite to interview');
});

test('candidate guidance is bound to the preview and only the newest estimate is current', function () {
    $today = now('America/New_York')->toDateString();
    $note = 'Bring your ASE credentials to our shop.';
    $data = ['next_steps' => $note, 'expected_response_on' => $today];
    $page = $this->post($this->preview, $data + $this->draft)->assertOk()->assertSee($note);
    $this->post($this->send, ['communication_preview' => $page->viewData('preview'), 'confirmed' => 1,
        'next_steps' => 'Changed after preview', 'expected_response_on' => '2030-01-01'])->assertSessionHasNoErrors();
    $message = ApplicationCommunication::sole();
    expect($message->expected_response_on->toDateString())->toBe($today)
        ->and($message->getRawOriginal('next_steps'))->not->toContain($note)
        ->and($message->toArray())->not->toHaveKey('next_steps')
        ->and(json_encode($this->entry->candidate->inbox()->sole()->data))->not->toContain($note, $today);
    $this->get($this->inbox)->assertSee($note)->assertSee('Expected response by');
    $this->actingAs($this->entry->candidate)->get($this->receipt)->assertOk()->assertSee('Application timeline')
        ->assertSee('Expected response by')->assertSee($note)->assertDontSee('Changed after preview')
        ->assertSeeInOrder(['Still under consideration', 'Reviewed by employer', 'Application submitted']);
    $this->travel(1)->day();
    $this->get($this->receipt)->assertSee('Expected response date passed')->assertDontSee('Not selected');
    $this->actingAs($this->owner)->post($this->send, ($this->review)(['communication_body' => 'We are still reviewing.']))->assertSessionHasNoErrors();
    $this->actingAs($this->entry->candidate)->get($this->receipt)->assertDontSee('Expected response date passed')
        ->assertSee('No response date has been shared')->assertSeeInOrder(['We are still reviewing.', $note, 'Original response estimate']);
});

test('invalid or expired guidance cannot be sent and final decisions cannot promise a follow up', function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-10 23:56', 'America/New_York'));
    $this->post($this->preview, ['expected_response_on' => '2027-01-09', 'next_steps' => str_repeat('X', 501)] + $this->draft)
        ->assertSessionHasErrors(['expected_response_on', 'next_steps'])->assertSessionMissing('_old_input.next_steps');
    $this->post($this->preview, ['expected_response_on' => '2027-01-12', 'next_steps' => 'Follow up', 'kind' => 'rejection'] + $this->draft)
        ->assertSessionHasErrors(['expected_response_on', 'next_steps']);
    $payload = ($this->review)(['expected_response_on' => '2027-01-10']);
    $this->travel(6)->minutes();
    $this->post($this->send, $payload)->assertSessionHasErrors('applications');
    $this->assertDatabaseCount('application_communications', 0);
});

test('a final decision clears the current guidance and keeps the shared transcript private', function () {
    $this->post($this->send, ($this->review)(['kind' => 'question', 'next_steps' => 'Reply with your availability.',
        'expected_response_on' => now()->addWeek()->toDateString()]))->assertSessionHasNoErrors();
    $this->actingAs($this->entry->candidate)->post(route('candidate.submissions.answer', [$this->entry, ApplicationCommunication::sole()]),
        ['candidate_answer' => 'Wednesday afternoon'])->assertSessionHasNoErrors();
    $this->actingAs($this->owner)->post($this->send, ($this->review)(['kind' => 'rejection', 'communication_body' => 'We have filled this position.']))->assertSessionHasNoErrors();
    $this->actingAs($this->entry->candidate)->get($this->receipt)->assertSee('Application outcome')
        ->assertDontSee('Expected response by')->assertDontSee('Send reply')->assertDontSee('other candidates')
        ->assertSeeInOrder(['We have filled this position.', 'Wednesday afternoon', 'Reply with your availability.']);
    $this->actingAs(User::factory()->create()->assignRole('candidate'))->get($this->receipt)->assertNotFound();
});

test('owners can manage private reusable templates and use only the supported fields', function () {
    $library = route('employer.applicants.templates');
    $template = ['name' => 'First review'] + $this->draft;
    $this->post($library, ['communication_body' => 'Hello {private_note}'] + $template)->assertSessionHasErrors('communication_body');
    $this->post($library, $template)->assertRedirect($library);
    $record = ApplicationResponseTemplate::sole();
    expect(DB::table('application_response_templates')->value('body'))->not->toContain('reviewing');
    $this->get($library)->assertOk()->assertSee('First review');
    $this->get(route('employer.applicants.compose', ['applications' => [$this->entry->id]]))->assertOk()->assertSee('Saved · First review');
    $url = route('employer.applicants.templates.update', $record);
    $this->actingAs(User::factory()->create()->assignRole('employer'))->get($library)->assertDontSee('First review');
    $this->put($url, $template)->assertNotFound();
    $this->delete($url)->assertNotFound();
    $this->actingAs($this->owner)->put($url, ['name' => 'Still reviewing'] + $template)->assertRedirect($library);
    expect($record->refresh()->name)->toBe('Still reviewing');
    $this->delete($url)->assertRedirect($library);
    $this->assertDatabaseCount('application_response_templates', 0);
});

test('each preview is private, confirmed once and bound to exact rendered recipients and text', function () {
    $second = ($this->apply)('Alex Jones');
    $data = ['applications' => [$second->id, $this->entry->id]] + $this->draft;
    $page = $this->post($this->preview, $data)->assertOk()->assertSee('Hello Casey Stone')->assertSee('Hello Alex Jones')
        ->assertSee('Service Advisor at Confidential')->assertDontSee('Private dealership');
    $this->assertDatabaseCount('application_communications', 0);
    $token = ['communication_preview' => $page->viewData('preview')];
    $this->post($this->send, $token)->assertSessionHasErrors('confirmed');
    $payload = $token + ['confirmed' => 1, 'kind' => 'rejection', 'communication_body' => 'Tampered message.'];
    $this->post($this->send, $payload)->assertRedirect($this->inbox);
    $this->post($this->send, $payload)->assertSessionHasErrors('applications');
    $this->assertDatabaseCount('application_communications', 2);
    $this->get(route('employer.actions.index'))->assertSee('0 open');
    $this->get($this->inbox)->assertSee('Still under consideration');
    expect($second->refresh()->reviewed_at)->not->toBeNull()->and($second->rejected_at)->toBeNull();
    expect(DB::table('application_communications')->value('body'))->not->toContain('Casey');
    $candidate = $this->entry->candidate;
    expect(json_encode($candidate->inbox()->sole()->data))->not->toContain('Casey', 'reviewing', 'Service Advisor');
    $this->actingAs($candidate)->get($this->receipt)->assertSee('Hello Casey Stone')->assertDontSee('Alex Jones')->assertDontSee('Tampered');
    $this->get(route('candidate.submissions.show', $second))->assertNotFound();
    $this->post($this->preview, $data)->assertForbidden();
});

test('one oversized personalized message stops a preview before sending to anyone', function () {
    $long = ($this->apply)('Alexander Montgomery Thompson');
    $this->post($this->preview, [
        'applications' => [$this->entry->id, $long->id], 'kind' => 'consideration',
        'communication_body' => str_repeat('Hello {name}. ', 80),
    ])->assertSessionHasErrors('communication_body');
    $this->assertDatabaseCount('application_communications', 0);
    expect($this->entry->refresh()->reviewed_at)->toBeNull();
});

test('expired, forged or stale previews fail the entire batch before changing the first recipient', function () {
    $second = ($this->apply)('Alex Jones');
    $changes = ['applications' => [$this->entry->id, $second->id]];
    $this->post($this->preview, ['applications' => [$second->id, $second->id]] + $this->draft)->assertSessionHasErrors('applications.0');
    $payload = ($this->review)($changes);
    $this->post($this->send, ['communication_preview' => 'forged'] + $payload)->assertSessionHasErrors('applications');
    $this->actingAs(User::factory()->create()->assignRole('employer'))->post($this->send, $payload)->assertSessionHasErrors('applications');
    $this->actingAs($this->owner);
    $this->travel(16)->minutes();
    $this->post($this->send, $payload)->assertSessionHasErrors('applications');
    $payload = ($this->review)($changes);
    $second->forceFill(['withdrawn_at' => now()])->save();
    $this->post($this->send, $payload)->assertSessionHasErrors('applications');
    $this->assertDatabaseCount('application_communications', 0);
    expect($this->entry->refresh()->reviewed_at)->toBeNull()->and($this->entry->candidate->notifications()->count())->toBe(0);
});

test('a private information request allows one answer, suppresses stale mail and returns to the owner queue', function () {
    $this->post($this->send, ($this->review)(['kind' => 'question', 'communication_body' => 'What is your experience with hybrids?']))->assertSessionHasNoErrors();
    $message = ApplicationCommunication::sole();
    $url = route('candidate.submissions.answer', [$this->entry, $message]);
    $candidate = $this->entry->candidate;
    $notice = $candidate->inbox()->sole();
    $this->get(route('employer.actions.index'))->assertSee('0 open');
    $this->post($this->preview, $this->draft)->assertSessionHasErrors('applications');
    $answer = ['candidate_answer' => 'Five years on hybrids <script>alert(1)</script>'];
    $this->actingAs(User::factory()->create()->assignRole('candidate'))->post($url, $answer)->assertNotFound();
    $this->actingAs($candidate)->get(route('candidate.submissions.index'))->assertSee('Information requested');
    $this->get($this->receipt)->assertOk()->assertSee('Send reply');
    $this->post($url, $answer)->assertRedirect($this->receipt);
    $this->post($url, $answer)->assertSessionHasErrors('candidate_answer');
    $this->get($this->receipt)->assertDontSee('Send reply')->assertSee($answer['candidate_answer']);
    expect(DB::table('application_communications')->value('answer'))->not->toContain('Five years');
    (new DeliverNotice($notice->id))->handle();
    expect($notice->refresh()->mail_status)->toBe('skipped');
    $this->actingAs($this->owner)->get(route('employer.applicants.record', $this->entry).'?tab=activity&type=messages')
        ->assertOk()->assertSeeInOrder(['Candidate replied', 'Information requested'])
        ->assertDontSee('Five years on hybrids')->assertDontSee('What is your experience with hybrids?');
    $this->get(route('employer.actions.index'))->assertSee('Review candidate reply');
    $this->get($this->inbox)->assertSee('Candidate replied')->assertSee($answer['candidate_answer'])->assertDontSee('<script>alert(1)</script>', false);
    $this->post($this->send, ($this->review)())->assertSessionHasNoErrors();
    $this->get(route('employer.actions.index'))->assertSee('0 open');
});

test('personalized invitations use the existing interview flow and personalized rejections close the application', function () {
    $this->post($this->send, ($this->review)(['kind' => 'video', 'communication_body' => 'Hello {name}, please join a video call.']))->assertSessionHasNoErrors();
    $this->actingAs($this->entry->candidate)->get($this->receipt)->assertSee('Hello Casey Stone, please join a video call.')->assertSee('Decline invitation');
    $this->patch(route('candidate.submissions.reply', $this->entry), ['reply' => 'interested'])->assertSessionHasNoErrors();
    $this->actingAs($this->owner)->get(route('employer.actions.index'))->assertSee('Schedule interview');
    $this->post($this->send, ($this->review)(['kind' => 'rejection', 'communication_body' => 'Thank you {name}. We filled the role.']))->assertSessionHasNoErrors();
    $this->actingAs($this->entry->candidate)->get($this->receipt)->assertSee('Thank you Casey Stone. We filled the role.')
        ->assertDontSee('other candidates')->assertDontSee('Decline invitation');
    expect($this->entry->refresh()->rejected_at)->not->toBeNull();
});

test('sharing a resume with an assigned recruiter never shares private questions or replies', function () {
    $this->entry->forceFill(['share_with_recruiter' => true])->save();
    $recruiter = User::factory()->create()->assignRole('employer');
    $this->company->hiringMembers()->forceCreate(['owner_id' => $this->owner->id, 'user_id' => $recruiter->id,
        'role' => 'recruiter', 'accepted_at' => now(), 'expires_at' => now()->addDay()]);
    $this->post(route('employer.applicants.pipeline', $this->entry),
        ['revision' => 0, 'assigned_to' => $recruiter->id, 'stage' => 'interested'])->assertSessionHasNoErrors();
    $this->post($this->send, ($this->review)(['kind' => 'question', 'communication_body' => 'Owner-only question text']))->assertSessionHasNoErrors();
    $this->actingAs($this->entry->candidate)->post(route('candidate.submissions.answer', [$this->entry, ApplicationCommunication::sole()]),
        ['candidate_answer' => 'Owner-only response text'])->assertSessionHasNoErrors();
    $this->actingAs($recruiter)->get($this->inbox)->assertSee('Casey Stone')->assertDontSee('Owner-only')->assertDontSee('Write update');
    $this->post($this->preview, $this->draft)->assertSessionHasErrors('applications');
    $this->actingAs($this->owner)->get($this->inbox)->assertSee('Owner-only response text');
});

test('withdrawal stops both delivery and answers even for an open request', function () {
    $this->post($this->send, ($this->review)(['kind' => 'question']))->assertSessionHasNoErrors();
    $candidate = $this->entry->candidate;
    $notice = $candidate->inbox()->sole();
    $this->actingAs($candidate)->patch(route('candidate.submissions.withdraw', $this->entry))->assertSessionHasNoErrors();
    $this->post(route('candidate.submissions.answer', [$this->entry, ApplicationCommunication::sole()]), ['candidate_answer' => 'Too late'])->assertNotFound();
    (new DeliverNotice($notice->id))->handle();
    expect($notice->refresh()->mail_status)->toBe('skipped');
    $this->actingAs($this->owner)->get($this->inbox)->assertDontSee('Casey Stone');
});

test('a pending offer invalidates a preview and closes the reply form', function () {
    $this->post($this->send, ($this->review)(['kind' => 'question']))->assertSessionHasNoErrors();
    $decision = ($this->review)(['kind' => 'rejection']);
    JobOffer::forceCreate([
        'owner_id' => $this->owner->id, 'candidate_id' => $this->entry->user_id, 'job_listing_id' => $this->job->id,
        'employer_id' => $this->company->id, 'application_submission_id' => $this->entry->id,
        'expires_at' => now()->addDays(7), 'terms' => ['salary' => 'Private'],
    ]);
    $this->post($this->send, $decision)->assertSessionHasErrors('applications');
    $this->actingAs($this->entry->candidate)->get($this->receipt)->assertDontSee('Send reply');
    $this->post(route('candidate.submissions.answer', [$this->entry, ApplicationCommunication::sole()]), ['candidate_answer' => 'Too late'])
        ->assertSessionHasErrors('candidate_answer');
});
