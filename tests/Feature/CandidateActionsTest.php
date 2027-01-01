<?php

use App\Enums\LinkType;
use App\Events\PortalChanged;
use App\Models\ApplicationSubmission;
use App\Models\Employer;
use App\Models\Interview;
use App\Models\JobListing;
use App\Models\JobOffer;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Dom\HTMLDocument;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-09 02:00:00 UTC'));
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->company = Employer::factory()->active()->for($this->owner)->create(['name' => 'Private Motors']);
    $this->candidate = User::factory()->create()->assignRole('candidate');
    $this->actingAs($this->candidate);
    $this->center = route('candidate.actions.index');
    $this->live = route('live.state', PortalChanged::channel($this->candidate));
    $this->apply = function (string $title, array $extra = []) {
        $job = JobListing::factory()->published()->for($this->company)->create([
            'title' => $title, 'workplace' => 'remote', 'city' => null, 'zip_code' => null,
            'state_code' => null, 'link_type' => LinkType::OnSite, 'is_confidential' => true,
        ]);

        return ApplicationSubmission::forceCreate($extra + [
            'job_listing_id' => $job->id, 'owner_id' => $this->owner->id, 'user_id' => $this->candidate->id,
            'job_title' => $title, 'company_name' => 'Confidential', 'applicant' => ['name' => 'Confidential applicant'],
        ]);
    };
    $this->invite = ['invited_at' => now()->subHour(), 'invitation' => 'phone'];
    $this->offer = fn ($entry) => JobOffer::forceCreate([
        'owner_id' => $this->owner->id, 'candidate_id' => $entry->user_id, 'job_listing_id' => $entry->job_listing_id,
        'employer_id' => $this->company->id, 'application_submission_id' => $entry->id,
        'terms' => ['salary' => 'Private offer terms'], 'expires_at' => now()->addHours(24),
    ]);
});

test('candidates see urgent decisions, due tracker follow-ups and incoming requests in order', function () {
    $letter = ($this->offer)(($this->apply)('Offer position', $this->invite));
    $question = ($this->apply)('Question position');
    $question->communications()->forceCreate(['kind' => 'question', 'body' => 'Private inquiry', 'expected_response_on' => now()->subWeek()]);
    ($this->apply)('Invitation position', $this->invite);
    $tracker = $this->candidate->applications()->create(['label' => 'Call shop', 'notes' => 'Private notes', 'follow_up_on' => '2027-01-08']);
    $this->candidate->applications()->create(['label' => 'Next week', 'follow_up_on' => '2027-01-13']);
    $this->get($this->center)->assertOk()->assertSeeInOrder(['5 open', 'Offer position', 'Call shop', 'Due today',
        'Invitation position', 'Question position', 'Next week'])->assertSee('Expires Jan 9 · 9:00 PM ET')
        ->assertSee(route('offers.show', $letter))->assertSee(route('candidate.applications.edit', $tracker))
        ->assertDontSee('Private offer terms')->assertDontSee('Confidential applicant')->assertDontSee('Private notes')
        ->assertDontSee('Private Motors')->assertDontSee('Private inquiry')->assertDontSee('Overdue');
    $dashboard = $this->get(route('dashboard'))->assertOk()->assertSee('View all actions')->assertSee('Offer position')
        ->assertSee('Invitation position')->assertSee(route('candidate.submissions.show', $question));
    // The submission is in recent history, but the question is outside the three priority actions.
    $actions = HTMLDocument::createFromString($dashboard->getContent(), LIBXML_NOERROR)
        ->querySelector('section[aria-labelledby="candidate-actions-heading"]');
    expect($actions->querySelectorAll('a.recruiting-action')->length)->toBe(3)
        ->and($actions->textContent)->not->toContain('Question position');
    $this->getJson($this->live.'?screen=candidate-actions&kind=question')->assertOk()
        ->assertSee('Question position')->assertDontSee('Offer position')->assertDontSee('Private inquiry');
    $this->getJson($this->live.'?screen=candidate-preview')->assertOk()->assertSee('5 open');
    $this->travel(1)->day();
    $this->get($this->center)->assertOk()->assertDontSee('Review offer')->assertSee('Overdue · Jan 8');
});

test('only the latest unanswered question and actionable invitations stay open', function () {
    $entry = ($this->apply)('Technician');
    $message = $entry->communications()->forceCreate(['kind' => 'question', 'body' => 'What hours?']);
    $invitation = ($this->apply)('Service writer', $this->invite);
    $old = ($this->apply)('Superseded');
    $old->communications()->forceCreate(['kind' => 'question', 'body' => 'Old question']);
    $old->communications()->forceCreate(['kind' => 'consideration', 'body' => 'Update']);
    ($this->apply)('Closed', $this->invite + ['rejected_at' => now()]);
    ($this->apply)('Withdrawn case', $this->invite + ['withdrawn_at' => now()]);
    $this->get($this->center)->assertOk()->assertSee('2 open')->assertSee('Answer question')->assertSee('Reply to invitation')
        ->assertDontSee('Superseded')->assertDontSee('Withdrawn case');
    $this->post(route('candidate.submissions.answer', [$entry, $message]), ['candidate_answer' => 'Mornings'])->assertSessionHasNoErrors();
    $this->patch(route('candidate.submissions.reply', $invitation), ['reply' => 'interested'])->assertSessionHasNoErrors();
    $this->getJson($this->live.'?screen=candidate-actions')->assertOk()->assertSee('0 open')->assertDontSee('Mornings');
});

test('only available interview proposals require action and a replacement respects the confirmed time', function () {
    $entry = ($this->apply)('Body technician', $this->invite + ['replied_at' => now(), 'interview_reply' => 'interested']);
    $meeting = Interview::forceCreate([
        'application_submission_id' => $entry->id, 'job_listing_id' => $entry->job_listing_id, 'timezone' => 'America/Denver',
        'duration' => 30, 'format' => 'phone', 'location' => 'Secret phone number', 'preparation' => 'Private prep',
        'slots' => [now()->addHour()->toDateTimeString(), now()->addDays(3)->toDateTimeString()], 'active_until' => now()->addDays(3),
    ]);
    $this->get($this->center)->assertOk()->assertSee('Choose interview time')->assertSee(route('interviews.show', $meeting))
        ->assertDontSee('Secret phone number')->assertDontSee('Private prep')->assertDontSee('Private Motors');
    $meeting->forceFill(['starts_at' => now()->addHours(2)])->save();
    $this->get($this->center)->assertSee('Review new times')->assertSee('Respond by 11:00 PM ET today');
    $meeting->forceFill(['slots' => [now()->subHour()->toDateTimeString()]])->save();
    $this->get($this->center)->assertSee('0 open');
    $meeting->forceFill(['slots' => [now()->addHour()->toDateTimeString()], 'status' => 'confirmed'])->save();
    $this->get($this->center)->assertSee('0 open');
});

test('follow-ups paginate under the correct filter and live refresh recovers an empty last page', function () {
    foreach (range(1, 13) as $n) {
        $item = $this->candidate->applications()->create(['label' => 'Tracker item '.$n, 'follow_up_on' => now()->addDays($n)->toDateString()]);
    }
    $this->candidate->applications()->create(['status' => 'archived', 'label' => 'Archived item', 'follow_up_on' => '2027-01-08']);
    $this->get($this->center.'?kind=follow')->assertOk()->assertSee('13 open')->assertDontSee('Tracker item 13')
        ->assertDontSee('Archived item')->assertSee($this->center.'?kind=follow&page=2');
    $url = $this->live.'?screen=candidate-actions&kind=follow&page=2';
    $this->getJson($url)->assertOk()->assertSee('Tracker item 13');
    $this->delete(route('candidate.applications.destroy', $item))->assertRedirect();
    $this->getJson($url)->assertOk()->assertSee('Tracker item 12')->assertDontSee('Tracker item 13');
});

test('the page and private refresh enforce candidate permissions and ownership', function () {
    ($this->apply)('Only mine', $this->invite);
    $this->getJson($this->center.'?kind=review')->assertUnprocessable();
    $this->getJson($this->live.'?screen=candidate-actions&kind=review')->assertUnprocessable();
    $this->actingAs(User::factory()->create()->assignRole('candidate'))->get($this->center)->assertOk()->assertDontSee('Only mine');
    $this->getJson($this->live.'?screen=candidate-actions')->assertForbidden();
    $this->actingAs($this->owner)->get($this->center)->assertForbidden();
    $this->getJson(route('live.state', PortalChanged::channel($this->owner)).'?screen=candidate-preview')->assertForbidden();
    $this->candidate->roles()->first()->revokePermissionTo('applications.own.update');
    $this->actingAs($this->candidate->fresh())->get($this->center)->assertOk()->assertDontSee('Only mine');
    $this->candidate->roles()->first()->revokePermissionTo('applications.own.view');
    $this->actingAs($this->candidate->fresh())->get($this->center)->assertForbidden();
    $this->getJson($this->live.'?screen=candidate-preview')->assertForbidden();
});
