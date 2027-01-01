<?php

use App\Enums\LinkType;
use App\Events\PortalChanged;
use App\Models\ApplicationSubmission;
use App\Models\Employer;
use App\Models\Interview;
use App\Models\JobListing;
use App\Models\JobOffer;
use App\Models\User;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    $this->travelTo('2027-01-04 14:00:00 UTC');
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->company = Employer::factory()->active()->for($this->owner)->create(['name' => 'Hidden Motors']);
    $this->candidate = User::factory()->create()->assignRole('candidate');
    $this->actingAs($this->candidate);
    $this->live = route('live.state', PortalChanged::channel($this->candidate)).'?screen=candidate-preview';
    $this->apply = function ($title, $extra = []) {
        $job = JobListing::factory()->remote()->published()->for($this->company)->create([
            'is_confidential' => true, 'link_type' => LinkType::OnSite, 'title' => $title,
        ]);

        return ApplicationSubmission::forceCreate($extra + [
            'user_id' => $this->candidate->id, 'owner_id' => $this->owner->id, 'job_listing_id' => $job->id,
            'job_title' => $title, 'company_name' => 'Confidential', 'applicant' => ['name' => 'Private snapshot'],
        ]);
    };
});

test('the dashboard counts all saved jobs and Quick Apply submissions independently of previews and private tracking', function () {
    $this->candidate->applications()->create(['label' => 'Private lead', 'notes' => 'Personal notes']);
    $this->get(route('dashboard'))->assertOk()->assertDontSee('Recent applications')
        ->assertDontSee('Upcoming interviews')->assertSee('Welcome tour')->assertSee('Job workspace');

    foreach (range(1, 5) as $index) {
        $entry = ($this->apply)('Application '.$index);
        $entry->listing->saves()->create(['user_id' => $this->candidate->id]);
    }
    $entry->forceFill(['withdrawn_at' => now()])->save();
    $page = $this->get(route('dashboard'))->assertOk()->assertSee('Withdrawn')
        ->assertSee(route('candidate.submissions.show', $entry))->assertDontSee('Personal notes')
        ->assertDontSee('Hidden Motors')->assertDontSee('Private snapshot');
    $activity = $page->viewData('activity');
    expect($activity['sentCount'])->toBe(5)->and($activity['savedCount'])->toBe(5)
        ->and($activity['recentSubmissions']->pluck('job_title')->all())->toBe(['Application 5', 'Application 4', 'Application 3']);
    $this->get(route('candidate.submissions.index'))->assertOk()->assertSee('Application 1');
    $this->actingAs(User::factory()->create()->assignRole('candidate'))->get(route('dashboard'))
        ->assertDontSee('Recent applications')->assertDontSee(route('candidate.submissions.show', $entry));
});

test('live activity keeps the candidate snapshot private and removes cancelled appointments and expired offers', function () {
    $entry = ($this->apply)('Service advisor', ['reviewed_at' => now(), 'invited_at' => now(), 'invitation' => 'phone',
        'interview_reply' => 'interested', 'replied_at' => now()]);
    $meeting = Interview::forceCreate([
        'application_submission_id' => $entry->id, 'job_listing_id' => $entry->job_listing_id,
        'starts_at' => now()->addDay(), 'active_until' => now()->addDay()->addHour(), 'duration' => 60,
        'timezone' => 'America/Denver', 'format' => 'phone', 'location' => 'Private number',
        'slots' => [], 'status' => 'confirmed', 'preparation' => 'Private preparation',
    ]);
    $second = ($this->apply)('Parts counter', ['reviewed_at' => now(), 'invited_at' => now(), 'invitation' => 'video']);
    $offer = JobOffer::forceCreate([
        'candidate_id' => $this->candidate->id, 'owner_id' => $this->owner->id, 'job_listing_id' => $second->job_listing_id,
        'employer_id' => $this->company->id, 'application_submission_id' => $second->id,
        'terms' => ['salary' => 'Private salary'], 'expires_at' => now()->addDay(),
    ]);
    $page = $this->get(route('dashboard'))->assertOk()->assertSee('Upcoming interviews')->assertSee('7:00 AM MST')
        ->assertSee(route('interviews.show', $meeting))->assertSee(route('offers.show', $offer));
    $activity = $page->viewData('activity');
    expect($activity['scheduledCount'])->toBe(1)->and($activity['pendingOffers'])->toBe(1);
    $content = $this->getJson($this->live)->assertOk()->json('list');
    expect($content)->toContain('Upcoming interviews', 'Review offer')
        ->not->toContain('Hidden Motors', 'Private salary', 'Private number', 'Private snapshot', 'Private preparation');

    $meeting->forceFill(['status' => 'cancelled'])->save();
    $offer->forceFill(['expires_at' => now()->subMinute()])->save();
    expect($this->getJson($this->live)->assertOk()->json('list'))->not->toContain('Upcoming interviews', 'Review offer');
    $this->candidate->roles()->first()->revokePermissionTo('applications.own.view');
    $this->actingAs($this->candidate->fresh())->get(route('dashboard'))->assertOk()
        ->assertDontSee('Recent applications')->assertDontSee('data-live-list="candidate-preview"', false);
    $this->getJson($this->live)->assertForbidden();
});
