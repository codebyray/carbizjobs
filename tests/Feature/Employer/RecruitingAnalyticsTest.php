<?php

use App\Models\CandidateProfile;
use App\Models\ContactRequest;
use App\Models\Employer;
use App\Models\Interview;
use App\Models\JobListing;
use App\Models\PipelineEntry;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-04 14:00:00', 'UTC'));
    Notification::fake();
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->company = Employer::factory()->active()->for($this->owner)->create(['name' => 'Summit Motors']);
    $this->candidate = User::factory()->create()->assignRole('candidate');
    $this->profile = CandidateProfile::forceCreate([
        'user_id' => $this->candidate->id, 'handle' => 'sam-hill', 'display_name' => 'Sam Hill', 'headline' => 'Mechanic',
        'skills' => 'Diesel', 'visibility' => 'employers', 'intro' => 'Experienced mechanic',
    ]);
    $this->contact = ContactRequest::forceCreate([
        'candidate_profile_id' => $this->profile->id, 'employer_id' => $this->company->id, 'sender_id' => $this->owner->id,
        'status' => 'accepted', 'responded_at' => now(), 'introduction' => 'Introduction',
    ]);
    $this->url = route('employer.analytics.recruiting');
    $this->addEntry = function (array $moves, ?Employer $company = null, ?CarbonImmutable $start = null) {
        $company ??= $this->company;
        $start ??= now()->subDays(5);
        $job = JobListing::factory()->published()->for($company)->create([
            'title' => 'Service Advisor', 'workplace' => 'remote', 'city' => null, 'state_code' => null, 'zip_code' => null,
        ]);
        $card = PipelineEntry::forceCreate([
            'job_listing_id' => $job->id, 'employer_id' => $company->id, 'user_id' => $company->user_id,
            'candidate_profile_id' => $this->profile->id, 'stage' => end($moves), 'created_at' => $start,
        ]);
        $previous = null;
        foreach ($moves as $hour => $stage) {
            $card->activities()->forceCreate(['stage' => $stage, 'previous_stage' => $previous, 'created_at' => $start->addHours($hour)]);
            $previous = $stage;
        }

        return $card;
    };
    $this->invite = function (PipelineEntry $entry, string $status, bool $confirmed = false, int $daysAgo = 1) {
        return Interview::forceCreate([
            'pipeline_entry_id' => $entry->id, 'job_listing_id' => $entry->job_listing_id,
            'contact_request_id' => $this->contact->id, 'timezone' => 'America/Denver', 'duration' => 45,
            'format' => 'phone', 'location' => 'Private number', 'slots' => [],
            'active_until' => now()->addDay(), 'status' => $status, 'created_at' => now()->subDays($daysAgo),
            'starts_at' => $confirmed ? now()->addHour() : null,
        ]);
    };
});

it('counts distinct progress, completed visits and the latest hire without treating skipped stages as visits', function () {
    $entry = ($this->addEntry)([0 => 'shortlisted', 4 => 'interviewing', 8 => 'shortlisted', 20 => 'interviewing', 24 => 'hired', 36 => 'offer', 48 => 'hired']);
    $entry->record(note: 'Secret hiring note');
    ($this->addEntry)(['hired']);
    ($this->addEntry)([0 => 'shortlisted', 8 => 'rejected']);
    ($this->addEntry)([0 => 'contacted', 72 => 'interviewing']);

    $page = $this->actingAs($this->owner)->get($this->url)->assertOk()
        ->assertSee('50%')->assertSee('2 days')->assertSee('1 measured hire')
        ->assertDontSee('Secret hiring note')->assertDontSee('Sam Hill');
    expect($page->headers->get('Cache-Control'))->toContain('no-store', 'private');
    expect($page->viewData('totals'))->toMatchArray(['entries' => 4, 'hired' => 2, 'timedHires' => 1, 'hiringSeconds' => 48 * 3600, 'rejected' => 1]);
    $stages = $page->viewData('stages');
    expect($stages['shortlisted'])->toMatchArray(['reached' => 2, 'advanced' => 1, 'visits' => 3, 'seconds' => 24 * 3600])
        ->and($stages['interviewing'])->toMatchArray(['reached' => 2, 'advanced' => 1, 'visits' => 2, 'current' => 1, 'waitingSeconds' => 48 * 3600])
        ->and($stages['interested']['reached'])->toBe(0);
});

it('measures invitations independently of entry date and keeps confirmations through changes', function () {
    $entry = ($this->addEntry)(['interested'], start: now()->subDays(50));
    foreach (['confirmed', 'requested', 'cancelled'] as $status) {
        ($this->invite)($entry, $status, true);
    }
    ($this->invite)($entry, 'cancelled');
    ($this->invite)($entry, 'declined');
    ($this->invite)($entry, 'proposed')->forceFill(['active_until' => now()])->save();
    ($this->invite)($entry, 'requested');
    ($this->invite)($entry, 'declined', false, 31);
    $page = $this->actingAs($this->owner)->get($this->url.'?listing='.$entry->job_listing_id)
        ->assertOk()->assertSee('42.9%')->assertDontSee('Private number')->assertSee('No pipeline entries');
    expect($page->viewData('totals'))->toMatchArray([
        'entries' => 0, 'invited' => 7, 'accepted' => 3, 'withdrawn' => 1, 'expired' => 1, 'declined' => 1, 'pending' => 1,
    ]);
    $this->contact->forceFill(['status' => 'closed'])->save();
    $this->get($this->url)->assertOk()->assertSee('No recruiting activity');
});

it('filters by UTC calendar date, company and listing and preserves navigation', function () {
    $start = now()->startOfDay()->subDays(6);
    $card = ($this->addEntry)(['interested'], start: $start);
    ($this->invite)($card, 'declined');
    ($this->addEntry)(['hired'], start: $start->subSecond());
    $second = Employer::factory()->active()->for($this->owner)->create(['name' => 'Other Motors']);
    ($this->addEntry)(['hired'], $second);

    $this->actingAs($this->owner);
    $this->get(route('employer.analytics'))->assertOk()->assertSee(route('employer.analytics.recruiting', ['days' => 30]));
    $this->get(route('employer.pipeline.index'))->assertOk()->assertSee($this->url);
    $page = $this->get($this->url.'?days=7')->assertOk();
    expect($page->viewData('comparison')->total())->toBe(2)
        ->and($page->viewData('totals'))->toMatchArray(['entries' => 2, 'hired' => 1, 'invited' => 1]);
    $page = $this->get($this->url.'?company='.$this->company->id)->assertOk()->assertSee('Position performance');
    expect($page->viewData('totals'))->toMatchArray(['entries' => 2, 'hired' => 1]);
    $page = $this->get($this->url.'?listing='.$card->job_listing_id)->assertOk()
        ->assertSee(route('employer.pipeline.index', ['company' => $this->company->id, 'listing' => $card->job_listing_id]));
    expect($page->viewData('totals'))->toMatchArray(['entries' => 1, 'hired' => 0, 'invited' => 1]);
    $this->get($this->url.'?company='.$second->id.'&listing='.$card->job_listing_id)->assertNotFound();
    $this->getJson($this->url.'?days=4&by=user')->assertUnprocessable()->assertJsonValidationErrors(['days', 'by']);
});

it('keeps private profiles, inaccessible companies and other owners out of all metrics', function () {
    $other = User::factory()->create()->assignRole('employer');
    $company = Employer::factory()->active()->for($other)->create(['name' => 'Other owner']);
    $foreign = ($this->addEntry)(['hired'], $company);
    $this->get($this->url)->assertRedirect();
    $this->actingAs($this->candidate)->get($this->url)->assertForbidden();
    $this->actingAs($this->owner)->get($this->url)->assertOk()->assertSee('No recruiting activity')->assertDontSee('Other owner');
    $this->get($this->url.'?company='.$company->id)->assertNotFound();
    $this->get($this->url.'?listing='.$foreign->job_listing_id)->assertNotFound();
    $entry = ($this->addEntry)(['interested']);
    ($this->invite)($entry, 'proposed');
    $this->profile->forceFill(['visibility' => 'private'])->save();
    $this->get($this->url)->assertOk()->assertSee('No recruiting activity');
    $this->profile->forceFill(['visibility' => 'employers'])->save();
    $this->company->forceFill(['status' => 'suspended'])->save();
    $this->get($this->url)->assertOk()->assertSee('No recruiting activity')->assertDontSee('Summit Motors');
    $this->get($this->url.'?company='.$this->company->id)->assertNotFound();
});

it('keeps the full totals while paging through positions', function () {
    foreach (range(1, 11) as $i) {
        ($this->addEntry)(['shortlisted']);
    }
    $page = $this->actingAs($this->owner)->get($this->url.'?by=listing&page=2&days=365')->assertOk();
    expect($page->viewData('comparison'))->toHaveCount(1)
        ->and($page->viewData('totals')['entries'])->toBe(11);
});

it('requires both view permissions and does not require pipeline editing access', function () {
    $role = $this->owner->roles()->first();
    $role->revokePermissionTo('applications.own.update');
    $this->actingAs($this->owner->fresh())->get($this->url)->assertOk();
    $role->revokePermissionTo('applications.own.view');
    $this->actingAs($this->owner->fresh())->get($this->url)->assertForbidden();
    $this->get(route('employer.analytics'))->assertOk()->assertDontSee($this->url);
    $role->givePermissionTo('applications.own.view');
    $role->revokePermissionTo('jobs.own.view');
    $this->actingAs($this->owner->fresh())->get($this->url)->assertForbidden();
});
