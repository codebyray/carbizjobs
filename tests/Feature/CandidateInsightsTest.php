<?php

use App\Enums\LinkType;
use App\Enums\NoticeTopic;
use App\Jobs\DeliverNotice;
use App\Models\ApplicationSubmission;
use App\Models\Employer;
use App\Models\JobListing;
use App\Models\JobOffer;
use App\Models\User;
use App\Notifications\PortalNotice;
use Carbon\CarbonImmutable;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-03-15 14:00 UTC'));
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    $this->candidate = User::factory()->create()->assignRole('candidate');
    $this->other = User::factory()->create()->assignRole('candidate');
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->company = Employer::factory()->active()->for($this->owner)->create();
    $this->apply = function (array $extra = []) {
        $job = JobListing::factory()->published()->for($this->company)->create([
            'workplace' => 'remote', 'city' => null, 'zip_code' => null, 'state_code' => null, 'link_type' => LinkType::OnSite,
        ]);

        return ApplicationSubmission::forceCreate($extra + [
            'user_id' => $this->candidate->id, 'job_listing_id' => $job->id, 'owner_id' => $this->owner->id,
            'applicant' => ['name' => 'Private Applicant', 'email' => 'secret@example.org'],
            'job_title' => 'Hidden title', 'company_name' => 'Hidden business', 'created_at' => now()->subDays(2),
        ]);
    };
    $this->url = route('candidate.insights.index');
});

test('insights only show the signed-in candidate, with validated reporting periods', function () {
    ($this->apply)(['user_id' => $this->other->id]);
    $this->get($this->url)->assertRedirect(route('login'));
    $this->actingAs($this->owner)->get($this->url)->assertForbidden();
    $this->actingAs($this->candidate)->get($this->url.'?user_id='.$this->other->id)
        ->assertOk()->assertSee('No Quick Apply submissions')->assertViewHas('days', 30)->assertViewHas('hasActivity', false);
    $this->getJson($this->url.'?days=31')->assertJsonValidationErrors('days');
    foreach (['2027-03-15', '2027-03-09', '2027-02-30'] as $week) {
        $this->getJson($this->url.'?week='.$week)->assertJsonValidationErrors('week');
    }
    $this->getJson($this->url.'?days=7&week=2027-03-08')->assertJsonValidationErrors('days');
    $this->candidate->roles()->first()->revokePermissionTo('applications.own.view');
    $this->actingAs($this->candidate->fresh())->get($this->url)->assertForbidden();
});

test('only first responses and distinct application conversions count, with tracker-only activity separate', function () {
    $at = now()->subDays(2);
    $receipt = ($this->apply)(['invited_at' => $at->addHours(4), 'invitation' => 'video', 'hired_at' => $at->addDay()]);
    $receipt->communications()->forceCreate(['kind' => 'question', 'created_at' => $at->addHours(2), 'body' => 'Hidden question']);
    JobOffer::forceCreate([
        'owner_id' => $this->owner->id, 'candidate_id' => $receipt->user_id, 'job_listing_id' => $receipt->job_listing_id,
        'employer_id' => $this->company->id, 'application_submission_id' => $receipt->id, 'created_at' => $at->addHours(11),
        'expires_at' => now()->addWeek(), 'terms' => ['salary' => 'Hidden amount'],
    ]);
    ($this->apply)(['rejected_at' => $at->addHours(8)]);
    ($this->apply)(['reviewed_at' => $at->addHour()]);
    ($this->apply)(['withdrawn_at' => $at->addHour(), 'invited_at' => $at->addHours(2)]);
    ($this->apply)(['user_id' => $this->other->id, 'rejected_at' => now()]);
    $card = ['applied_on' => $at->toDateString(), 'status' => 'offer', 'label' => 'Hidden label', 'notes' => 'Hidden notes'];
    $this->candidate->applications()->create(['job_listing_id' => $receipt->job_listing_id] + $card);
    $linked = $this->candidate->applications()->create($card);
    $linked->forceFill(['application_submission_id' => $receipt->id])->save();
    $this->candidate->applications()->create($card);
    $this->other->applications()->create($card);
    $page = $this->actingAs($this->candidate)->get($this->url.'?days=7')->assertOk()
        ->assertSee('66.7%')->assertSee('25%')->assertSee('5 hr')->assertDontSee('Hidden')->assertDontSee('secret@example.org');
    expect($page->viewData('counts'))->toMatchArray(['sent' => 4, 'eligible' => 3, 'responses' => 2, 'invites' => 1,
        'offers' => 1, 'hires' => 1, 'withdrawn' => 1, 'median' => 18000])
        ->and($page->viewData('series')['tracked']['total'])->toBe(1);
});

test('the Eastern week spans daylight saving and includes older replies without inflating conversion rates', function () {
    ($this->apply)(['created_at' => '2027-03-08 04:59:59', 'invited_at' => '2027-03-08 05:00:00']);
    ($this->apply)(['created_at' => '2027-03-08 05:00:00', 'rejected_at' => '2027-03-15 04:00:00']);
    ($this->apply)(['created_at' => '2027-03-15 03:59:59']);
    ($this->apply)(['created_at' => '2027-03-15 04:00:00']);
    $page = $this->actingAs($this->candidate)->get($this->url.'?week=2027-03-08')->assertOk()->assertSee('0%');
    $series = $page->viewData('series');
    expect($page->viewData('counts'))->toMatchArray(['sent' => 2, 'responses' => 0, 'median' => null, 'invites' => 0])
        ->and($series['responses']['total'])->toBe(1)
        ->and($series['invites']['points'][0])->toBe([1, 0])
        ->and($series['sent']['previous'])->toBe(1)
        ->and($series['sent']['points'][6])->toBe([1, 1]);
});

test('weekly summaries are opt-in, activity-only, deduplicated and link to the completed week', function () {
    Notification::fake();
    ($this->apply)(['invited_at' => now()->subDay()]);
    $command = 'candidates:weekly-digest';
    $this->artisan($command)->expectsOutputToContain('0 new digests')->assertSuccessful();
    $this->actingAs($this->candidate)->get(route('notifications.preferences'))->assertSee(NoticeTopic::JobSearchDigest->label());
    $this->put(route('notifications.save'), ['channels' => ['job_search_digest' => ['mail' => 1, 'inbox' => 1]]])->assertSessionHasNoErrors();
    $this->other->forceFill(['notification_preferences' => ['job_search_digest' => ['inbox' => true]]])->save();
    $this->artisan($command.' --dry-run')->expectsOutputToContain('1 eligible digests')->assertSuccessful();
    expect($this->candidate->notifications()->count())->toBe(0);
    $this->artisan($command)->expectsOutputToContain('1 new digests')->assertSuccessful();
    $this->artisan($command)->expectsOutputToContain('0 new digests')->assertSuccessful();
    $notice = $this->candidate->notifications()->sole();
    expect($notice->inbox)->toBeTruthy()
        ->and($notice->data['message'])->toContain('1 submission', '1 first response', '1 interview invitation')
        ->and(json_encode($notice->data))->not->toContain('Hidden', 'Private Applicant', 'secret@example.org');
    (new DeliverNotice($notice->id))->handle();
    Notification::assertSentTo($this->candidate, PortalNotice::class, function ($message) {
        $html = (string) $message->toMail($this->candidate)->render();
        expect($html)->toContain('1 submission', $this->url.'?week=2027-03-08')->not->toContain('Hidden', 'Private Applicant');

        return true;
    });
});

test('queued weekly summaries recheck access, activity and timeliness', function (string $change) {
    Notification::fake();
    $entry = ($this->apply)();
    $this->candidate->forceFill(['notification_preferences' => ['job_search_digest' => ['mail' => true]]])->save();
    $this->artisan('candidates:weekly-digest')->assertSuccessful();
    $notice = $this->candidate->notifications()->sole();
    expect($notice->inbox)->toBeFalsy();
    match ($change) {
        'opt out' => $this->candidate->forceFill(['notification_preferences' => []])->save(),
        'deleted' => $entry->delete(),
        'stale' => $this->travel(7)->days(),
        'role' => $this->candidate->removeRole('candidate'),
    };
    (new DeliverNotice($notice->id))->handle();
    Notification::assertNothingSent();
    expect($notice->refresh()->mail_status)->toBe('skipped');
})->with(['opt out', 'deleted', 'stale', 'role']);
