<?php

use App\Enums\HiringStage;
use App\Enums\LinkType;
use App\Models\ApplicationSubmission;
use App\Models\Employer;
use App\Models\Finalist;
use App\Models\Interview;
use App\Models\JobListing;
use App\Models\JobOffer;
use App\Models\PipelineEntry;
use App\Models\PlatformSetting;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-15 12:00 UTC'));
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    Notification::fake();
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->company = Employer::factory()->active()->for($this->owner)->create();
    $this->job = JobListing::factory()->published()->remote()->for($this->company)->create([
        'link_type' => LinkType::OnSite, 'application_questions' => ['Describe your training'],
    ]);
    $this->candidate = User::factory()->create()->assignRole('candidate');
    $this->entry = fn (array $fields = []) => ApplicationSubmission::forceCreate($fields + [
        'job_listing_id' => $this->job->id, 'owner_id' => $this->owner->id, 'user_id' => $this->candidate->id,
        'job_title' => $this->job->title, 'company_name' => $this->company->name, 'created_at' => now()->subDays(2),
        'applicant' => ['name' => 'Private Candidate', 'email' => $this->candidate->email],
    ]);
    $this->url = route('employer.analytics.screening');
    $this->actingAs($this->owner);
    $this->report = fn (string $query = '') => $this->get($this->url.$query)->assertOk()
        ->assertHeaderContains('Cache-Control', 'no-store')->assertDontSee('Private Candidate')
        ->assertDontSee($this->candidate->email)->assertDontSee('Confidential text')->viewData('report');
});

test('only real screened form starts count, and later job edits do not rewrite history', function () {
    $this->get($this->url)->assertOk()->assertSee('No screening or hiring activity');
    $form = route('candidate.submissions.create', $this->job);
    $this->actingAs($this->candidate)->get($form, ['Purpose' => 'prefetch'])->assertOk();
    $this->assertDatabaseMissing('listing_events', ['event' => 'apply_start']);
    $this->get($form)->assertOk();
    $this->get($form)->assertOk();
    $data = ['experience' => 'Confidential text', 'consent' => '1', 'published_at' => $this->job->published_at->timestamp,
        'version' => $this->job->applicationVersion($this->candidate)];
    $this->post($form, $data)->assertSessionHasErrors('answers.0');
    $this->assertDatabaseMissing('listing_events', ['event' => 'apply_submit']);
    $this->post($form, ['answers' => ['Confidential text']] + $data)->assertSessionHasNoErrors();
    $this->job->update(['application_questions' => null]);
    $this->actingAs($this->owner);
    expect(($this->report)()['totals'])->toMatchArray(['starts' => 1, 'completed' => 1, 'pending' => 0,
        'applications' => 1, 'screened' => 1, 'plain' => 0]);
    expect($this->job->fresh()->hasScreening())->toBeFalse();
    $this->job->forceFill(['experience_years' => 2])->save();
    expect($this->job->fresh()->hasScreening())->toBeTrue();
});

test('session matching respects job, order, the reporting window and the 24 hour grace period', function () {
    $other = JobListing::factory()->published()->remote()->for($this->company)->create();
    $add = fn ($session, $event, $hours, $screen = true, $job = null) => DB::table('listing_events')->insert([
        'job_listing_id' => $job ?? $this->job->id, 'event' => $event, 'source' => 'direct',
        'visitor_id' => $session, 'created_at' => now()->subHours($hours), 'has_screening' => $screen,
    ]);
    $a = (string) Str::uuid();
    $b = (string) Str::uuid();
    $add($a, 'apply_start', 50);
    $add($a, 'apply_submit', 25, true, $other->id);
    $add($a, 'apply_start', 23);
    $add($b, 'apply_submit', 25);
    $add($b, 'apply_start', 24);
    $add((string) Str::uuid(), 'apply_start', 48, null);
    $add((string) Str::uuid(), 'apply_start', 48, false);
    $add((string) Str::uuid(), 'apply_start', 192);
    expect(($this->report)('?days=7')['totals'])->toMatchArray(['starts' => 2, 'completed' => 0, 'abandoned' => 1, 'pending' => 1]);
    $add($b, 'apply_submit', 0);
    expect(($this->report)()['totals'])->toMatchArray(['starts' => 3, 'completed' => 1, 'abandoned' => 1, 'pending' => 1]);
});

test('a completed interview counts only once per application and only confirmed hires convert finalists', function () {
    $entry = ($this->entry)(['has_screening' => true]);
    $second = ($this->entry)(['user_id' => User::factory()->create()->id, 'has_screening' => false]);
    foreach ([$entry, $entry, $second] as $i => $application) {
        Interview::forceCreate(['application_submission_id' => $application->id, 'round_number' => $i + 1,
            'job_listing_id' => $this->job->id, 'timezone' => 'America/Denver', 'duration' => 30,
            'format' => 'phone', 'location' => 'Confidential text', 'slots' => [],
            'status' => $i === 2 ? 'cancelled' : 'confirmed', 'attendance' => 'completed',
            'starts_at' => now()->subHours(4 - $i), 'active_until' => now()->subHours(3 - $i)]);
    }
    $item = Finalist::forceCreate(['owner_id' => $this->owner->id, 'candidate_id' => $this->candidate->id,
        'job_listing_id' => $this->job->id, 'application_submission_id' => $entry->id, 'round' => 2, 'status' => 'offer']);
    $item->reviews()->forceCreate(['round' => 1, 'due_on' => today(), 'submitted_at' => now(), 'feedback' => 'Confidential text']);
    $item->reviews()->forceCreate(['round' => 2, 'due_on' => today(), 'cancelled_at' => now()]);
    $offer = JobOffer::forceCreate(['owner_id' => $this->owner->id, 'candidate_id' => $this->candidate->id,
        'employer_id' => $this->company->id, 'job_listing_id' => $this->job->id, 'application_submission_id' => $entry->id,
        'terms' => ['Confidential text'], 'expires_at' => now()->addDay(), 'status' => 'accepted', 'hiring_started_at' => $entry->created_at]);
    expect(($this->report)()['totals'])->toMatchArray(['applications' => 2, 'interviewed' => 1, 'screened_interviews' => 1,
        'plain' => 1, 'plain_interviews' => 0, 'finalists' => 1, 'offer' => 1, 'hired' => 0, 'submitted' => 1, 'requested' => 1]);
    $offer->forceFill(['hired_at' => now()])->save();
    expect(($this->report)()['totals']['hired'])->toBe(1);
    $entry->forceFill(['withdrawn_at' => now()])->save();
    expect(($this->report)()['totals'])->toMatchArray(['applications' => 1, 'interviewed' => 0, 'finalists' => 0, 'hired' => 0]);
    expect($entry->fresh()->reviewed_at)->toBeNull();
    Notification::assertNothingSent();
});

test('position pages preserve the company totals and exclude records from previous owners', function () {
    $jobs = JobListing::factory()->count(11)->published()->remote()->for($this->company)->create();
    foreach ($jobs as $job) {
        ($this->entry)(['job_listing_id' => $job->id]);
    }
    ($this->entry)(['owner_id' => User::factory()->create()->assignRole('employer')->id]);
    $page = $this->get($this->url.'?company='.$this->company->id.'&days=7&page=2')->assertOk();
    expect($page->viewData('report')['totals']['applications'])->toBe(11)
        ->and($page->viewData('comparison')->count())->toBe(1)
        ->and($page->viewData('comparison')->previousPageUrl())->toContain('days=7', 'company='.$this->company->id, '#positions');
    expect(($this->report)('?listing='.$this->job->id)['totals']['applications'])->toBe(0);
});

test('stage durations distinguish repeat visits from active waits and ignore private notes', function () {
    $card = PipelineEntry::forceCreate(['user_id' => $this->owner->id, 'employer_id' => $this->company->id,
        'application_submission_id' => ($this->entry)()->id, 'job_listing_id' => $this->job->id, 'stage' => 'shortlisted']);
    foreach ([HiringStage::Interviewing, HiringStage::Shortlisted, HiringStage::Interviewing] as $stage) {
        $this->travel(2)->hours();
        $card->moveTo($stage, $this->owner->id);
        $card->save();
    }
    $this->travel(1)->hour();
    $card->record(note: 'Confidential text');
    $this->travel(2)->hours();
    $report = ($this->report)('?listing='.$this->job->id);
    expect($report['stages']['shortlisted'])->toMatchArray(['visits' => 2, 'seconds' => 14400, 'current' => 0])
        ->and($report['stages']['interviewing'])->toMatchArray(['visits' => 1, 'waitingSeconds' => 10800, 'current' => 1]);
});

test('screening results are limited to entitled owners and the exact company, position and period', function () {
    ($this->entry)(['created_at' => now()->subDays(8)]);
    $second = Employer::factory()->active()->for($this->owner)->create();
    $job = JobListing::factory()->published()->remote()->for($this->company)->create();
    expect(($this->report)('?listing='.$this->job->id)['totals']['applications'])->toBe(1)
        ->and(($this->report)('?listing='.$this->job->id.'&days=7')['totals']['applications'])->toBe(0)
        ->and(($this->report)('?listing='.$job->id)['totals']['applications'])->toBe(0);
    $this->get($this->url.'?company='.$second->id.'&listing='.$this->job->id)->assertNotFound();
    $this->getJson($this->url.'?days=365')->assertUnprocessable();
    $recruiter = User::factory()->create()->assignRole('employer');
    $this->company->hiringMembers()->forceCreate(['owner_id' => $this->owner->id, 'user_id' => $recruiter->id,
        'role' => 'recruiter', 'accepted_at' => now(), 'expires_at' => now()->addDay()]);
    $this->actingAs($recruiter)->get($this->url.'?company='.$this->company->id)->assertNotFound();
    $this->get($this->url.'?listing='.$this->job->id)->assertNotFound();
    $this->get($this->url)->assertOk()->assertSee('Company approval required');
    $this->actingAs($this->candidate)->get($this->url)->assertForbidden();
    PlatformSetting::findOrFail(1)->forceFill(['options' => ['enforce_plans' => true]])->save();
    $this->actingAs($this->owner)->get($this->url.'?listing='.$this->job->id)->assertViewHas('report', null)->assertSee('Compare plans');
    $this->company->planGrants()->forceCreate(['subscription_plan_id' => SubscriptionPlan::whereName('Pro')->sole()->id,
        'starts_at' => now(), 'ends_at' => now()->addDay()]);
    expect(($this->report)('?listing='.$this->job->id)['totals']['applications'])->toBe(1);
});
