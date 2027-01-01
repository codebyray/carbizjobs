<?php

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
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->company = Employer::factory()->active()->for($this->owner)->create();
    $this->job = JobListing::factory()->remote()->published()->for($this->company)->create(['title' => 'Service advisor']);
    $this->actingAs($this->owner);
    $this->apply = function (array $extra = []) {
        return ApplicationSubmission::forceCreate($extra + [
            'owner_id' => $this->owner->id, 'job_listing_id' => $this->job->id, 'user_id' => User::factory()->create()->assignRole('candidate')->id,
            'applicant' => ['name' => 'Alex Applicant'], 'company_name' => $this->company->name, 'job_title' => $this->job->title,
        ]);
    };
});

test('the employer overview links accurate hiring and listing counts to the appropriate queues', function () {
    ($this->apply)();
    ($this->apply)(['withdrawn_at' => now()]);
    $reviewed = ($this->apply)(['reviewed_at' => now()]);
    $offer = JobOffer::forceCreate([
        'owner_id' => $this->owner->id, 'candidate_id' => $reviewed->user_id, 'job_listing_id' => $this->job->id,
        'employer_id' => $this->company->id, 'application_submission_id' => $reviewed->id, 'expires_at' => now()->addDays(7),
        'terms' => ['salary' => 'Private offer terms'],
    ]);
    $this->job->forceFill(['expires_at' => now()->addDay(), 'link_health' => 'broken'])->save();
    JobListing::factory()->remote()->published()->create(['link_health' => 'broken', 'expires_at' => now()->addDay()]);

    $this->get(route('dashboard'))->assertOk()->assertSee('<h1>Employer dashboard</h1>', false)
        ->assertViewHas('newApplications', 1)->assertViewHas('pendingOffers', 1)
        ->assertViewHas('broken', 1)->assertViewHas('expiring', 1)
        ->assertSee(route('employer.applicants.index', ['status' => 'new']))
        ->assertSee(route('offers.index', ['view' => 'pending']))->assertDontSee('Private offer terms')
        ->assertSee(route('employer.listings.health', ['filter' => 'broken']));
    $offer->forceFill(['expires_at' => now()->subMinute()])->save();
    $this->get(route('dashboard'))->assertViewHas('pendingOffers', 0);

    $this->owner->roles()->first()->revokePermissionTo('applications.own.view');
    $this->actingAs($this->owner->fresh())->get(route('dashboard'))->assertOk()
        ->assertViewMissing('newApplications')->assertViewMissing('meetings')->assertViewMissing('pendingOffers')
        ->assertDontSee('Alex Applicant')->assertDontSee('Upcoming interviews');
});

test('scheduled appointments respect interviewer consent and exclude cancellations and private materials', function () {
    $recruiter = User::factory()->create()->assignRole('employer');
    $seat = $this->company->hiringMembers()->forceCreate([
        'owner_id' => $this->owner->id, 'user_id' => $recruiter->id,
        'role' => 'recruiter', 'accepted_at' => now()->subDays(3), 'expires_at' => now()->addDay(),
    ]);
    $entry = ($this->apply)(['reviewed_at' => now(), 'invitation' => 'video', 'invited_at' => now(), 'interview_reply' => 'interested', 'replied_at' => now()]);
    $meeting = Interview::forceCreate([
        'application_submission_id' => $entry->id, 'job_listing_id' => $this->job->id,
        'interviewer_id' => $seat->id, 'interviewer_approved_at' => now(),
        'starts_at' => now()->addDay(), 'active_until' => now()->addDay()->addHour(), 'duration' => 60,
        'timezone' => 'America/Denver', 'format' => 'video', 'location' => 'Private meeting link',
        'slots' => [], 'status' => 'confirmed', 'preparation' => 'Owner preparation',
    ]);
    $this->get(route('dashboard'))->assertOk()->assertViewHas('scheduledCount', 1)
        ->assertSee(route('interviews.show', $meeting))->assertSee('Alex Applicant')->assertSee('Video call')
        ->assertDontSee('Private meeting link')->assertDontSee('Owner preparation');
    $this->actingAs($recruiter)->get(route('dashboard'))->assertOk()->assertViewHas('scheduledCount', 1)
        ->assertSee(route('interviews.brief', $meeting))->assertSee('Service advisor')
        ->assertDontSee('Alex Applicant')->assertDontSee('Owner preparation')->assertDontSee('Private meeting link');
    $meeting->forceFill(['interviewer_approved_at' => null])->save();
    $this->get(route('dashboard'))->assertViewHas('scheduledCount', 0)->assertDontSee('Service advisor');
    $meeting->forceFill(['status' => 'cancelled'])->save();
    $this->actingAs($this->owner)->get(route('dashboard'))->assertViewHas('scheduledCount', 0)->assertSee('No interviews scheduled');
});

test('job management has a separate paginated and searchable owner-only page', function () {
    JobListing::factory()->remote()->count(10)->for($this->company)->create();
    JobListing::factory()->remote()->published()->create(['title' => 'Other company listing']);
    $manage = route('employer.listings.index');
    $this->get(route('dashboard'))->assertSee($manage)->assertSee('All listings (11)')
        ->assertViewHas('listings', fn ($jobs) => $jobs->count() === 3)->assertDontSee('Service advisor');
    $this->get($manage)->assertOk()->assertSee('<h1>Job listings</h1>', false)
        ->assertDontSee('Other company listing')->assertDontSee('Upcoming interviews')
        ->assertViewHas('listings', fn ($jobs) => $jobs->total() === 11 && $jobs->count() === 10);
    $this->get($manage.'?page=2')->assertOk()->assertSee('Service advisor');
    $this->get($manage.'?status=live&q=advisor')->assertOk()->assertSee('Service advisor')
        ->assertViewHas('listings', fn ($jobs) => $jobs->total() === 1);
    $this->actingAs(User::factory()->create()->assignRole('candidate'))->get($manage)->assertForbidden();
});
