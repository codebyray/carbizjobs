<?php

use App\Models\ExternalJob;
use App\Models\JobListing;
use App\Models\JobSource;
use App\Models\State;
use App\Models\User;
use App\Models\ZipCode;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    Http::preventStrayRequests();
    $this->seed([JobTaxonomySeeder::class, RolesAndPermissionsSeeder::class]);
    State::insert(['code' => 'CA', 'name' => 'California']);
    ZipCode::insert([
        ['code' => '92555', 'city' => 'Moreno Valley', 'state_code' => 'CA', 'aliases' => '[]', 'latitude' => 33.91, 'longitude' => -117.18],
        ['code' => '94102', 'city' => 'San Francisco', 'state_code' => 'CA', 'aliases' => '[]', 'latitude' => 37.78, 'longitude' => -122.42],
    ]);
    $this->url = route('jobs.compare');
    $this->add = fn (string $key) => $this->postJson($this->url, ['action' => 'add', 'key' => $key]);
    $this->partner = ExternalJob::factory()->for(JobSource::factory()->create(['is_enabled' => true, 'attribution' => 'Dealer openings']), 'source');
});

test('comparison distinguishes equal IDs, preserves order and limits even repeated requests to three visible jobs', function () {
    $this->get($this->url)->assertOk()->assertSee('No jobs selected')->assertHeaderContains('Cache-Control', 'no-store')
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    $jobs = JobListing::factory()->published()->count(3)->sequence(['title' => 'One'], ['title' => 'Two'], ['title' => 'Three'])->create();
    $other = $this->partner->create(['id' => $jobs[0]->id, 'title' => 'Partner role']);
    expect($jobs[0]->id)->toBe($other->id);
    ($this->add)('partner-'.$other->id)->assertOk()->assertJsonCount(1, 'items');
    ($this->add)('partner-'.$other->id)->assertJsonCount(1, 'items');
    ($this->add)('direct-'.$jobs[0]->id)->assertOk();
    ($this->add)('direct-'.$jobs[1]->id)->assertOk();
    ($this->add)('direct-'.$jobs[2]->id)->assertUnprocessable()->assertJsonCount(3, 'items');
    $this->get($this->url)->assertOk()->assertSeeInOrder(['Partner role', 'One', 'Two'])->assertDontSeeText('Three')
        ->assertSee('Dealer openings')->assertSee('Sign in to save')->assertDontSee($other->apply_url);
    $this->post($this->url, ['action' => 'remove', 'key' => 'partner-'.$other->id])->assertRedirect($this->url);
    $this->get($this->url)->assertDontSee('Partner role')->assertSeeText('One');
    $this->post($this->url, ['action' => 'clear'])->assertRedirect($this->url);
    $this->get($this->url)->assertSee('No jobs selected');
    $this->assertDatabaseCount('job_clicks', 0);
    $this->assertDatabaseCount('saved_jobs', 0);
    Http::assertNothingSent();
});

test('drafts, expired and withdrawn roles and invalid selection keys cannot reveal details or take a slot', function () {
    $draft = JobListing::factory()->create(['title' => 'Private role']);
    foreach (['direct-0', 'admin-1', 'partner--2', 'direct-1,2', 'direct-01'] as $bad) {
        ($this->add)($bad)->assertJsonValidationErrors('key');
    }
    ($this->add)('direct-'.$draft->id)->assertUnprocessable()->assertDontSee($draft->title);
    $partner = $this->partner->create(['title' => 'Removed on partner site']);
    $jobs = JobListing::factory()->published()->count(3)->create();
    ($this->add)('partner-'.$partner->id);
    ($this->add)('direct-'.$jobs[0]->id);
    ($this->add)('direct-'.$jobs[1]->id);
    $partner->forceFill(['withdrawn_at' => now()])->save();
    ($this->add)('direct-'.$jobs[2]->id)->assertOk()->assertJsonCount(3, 'items')->assertDontSee($partner->title);
    $this->travel(32)->days();
    $this->get($this->url)->assertOk()->assertSee('Unavailable jobs were removed')->assertSee('No jobs selected')
        ->assertDontSee($jobs[0]->title)->assertSessionHas('comparison.jobs', []);
});

test('comparison shows disclosed facts, keeps employers confidential and measures beyond the search radius', function () {
    $job = JobListing::factory()->published()->create([
        'required_skills' => ['Estimating'], 'preferred_equipment' => ['Tire changer'],
        'title' => 'Shop technician', 'ase_certifications' => ['A5', 'A6'], 'preferred_ase_certifications' => ['L1'],
        'guaranteed_hours' => 35, 'work_schedule' => 'four_tens', 'weekends' => 'none',
        'pay_basis' => 'flat_rate', 'pay_min_cents' => 3260, 'paid_training' => false, 'tool_allowance' => 800,
        'sign_on_bonus' => 2000, 'benefits' => 'Dental insurance', 'experience_years' => 0, 'is_confidential' => true,
    ]);
    $city = JobListing::factory()->published()->create(['city' => 'San Francisco', 'zip_code' => '94102']);
    $remote = JobListing::factory()->published()->remote()->create(['eligible_states' => ['CA']]);
    $this->postJson($this->url, ['action' => 'add', 'key' => 'direct-'.$job->id, 'origin' => '92555'])->assertOk();
    ($this->add)('direct-'.$city->id);
    ($this->add)('direct-'.$remote->id);
    $this->get($this->url)->assertOk()->assertSee('Confidential')->assertDontSee($job->employer->name)->assertDontSee($job->employer->publicUrl())
        ->assertSee($city->employer->publicUrl())->assertSee('From $32.60 flat rate')->assertSee('35 per week')->assertSee('Required ASE certifications')
        ->assertSee('Required skills')->assertSee('Estimating')->assertSee('Preferred equipment experience')->assertSee('Tire changer')
        ->assertSee('A5, A6')->assertSee('Preferred ASE certifications')->assertSee('L1')->assertSee('$800 per year')
        ->assertSee('Four 10-hour days')->assertSee('No weekends')->assertSee('No experience required')
        ->assertSee('$2,000')->assertSee('Dental insurance')->assertSee('Paid training')->assertSeeText('No')
        ->assertSee('Under 1 mi')->assertSee('Remote · CA')
        ->assertViewHas('groups', fn ($groups) => (float) $groups['Location and schedule']['Distance']['direct-'.$city->id] > 300);
    $location = route('jobs.compare.location');
    $this->post($location, ['origin' => 'Unknown town'])->assertSessionHasErrors('origin')->assertSessionHas('comparison.origin', '92555');
    $this->post($location, ['origin' => 'San Francisco, CA'])->assertRedirect($this->url)->assertSessionHas('comparison.origin', 'San Francisco, CA');
    $this->post($location, ['origin' => ''])->assertRedirect($this->url);
    $this->get($this->url)->assertDontSee('Under 1 mi');
});

test('candidate comparison integrates private matches, saved jobs, quick apply and tracked partner actions', function () {
    $user = User::factory()->create()->assignRole('candidate');
    $user->recommendation_preferences = ['experience_years' => 3, 'location' => '92555', 'specialties' => ['Never displayed']];
    $user->save();
    $job = JobListing::factory()->published()->create(['link_type' => 'onsite', 'experience_years' => 2]);
    $external = $this->partner->create(['link_type' => 'details', 'title' => 'Partner details']);
    $portal = 'https://app.carbizjobs.test/jobs/compare';
    $this->actingAs($user)->postJson($portal, ['action' => 'add', 'key' => 'direct-'.$job->id])->assertOk();
    ($this->add)('partner-'.$external->id)->assertOk();
    $this->get($this->url)->assertOk()->assertSee('Under 1 mi')->assertSee('Your job match')->assertDontSee('Never displayed')
        ->assertSee('Quick Apply')->assertSee(route('candidate.submissions.create', $job->id))
        ->assertSee(route('jobs.out', ['partner', $external->id, 'via' => 'comparison']))->assertSee('View job details')
        ->assertSee('Save job')->assertDontSee($external->apply_url);
    $bookmark = route('candidate.bookmark', ['direct', $job->id]);
    $data = ['return_to' => 'comparison', 'via' => 'comparison'];
    $this->put($bookmark, $data)->assertRedirect($this->url);
    $this->get($this->url)->assertSee('Remove saved job')->assertSee($external->title);
    $this->assertDatabaseHas('listing_events', ['job_listing_id' => $job->id, 'event' => 'save', 'source' => 'comparison']);
    $this->delete($bookmark, $data)->assertRedirect($this->url);
    $this->assertDatabaseCount('saved_jobs', 0);
    $this->assertDatabaseCount('job_clicks', 0);
    $this->actingAs(User::factory()->create()->assignRole('employer'))->postJson($portal, ['action' => 'clear'])->assertForbidden();
    $this->get($this->url)->assertDontSee('Your job match')->assertDontSee('Under 1 mi')->assertDontSee('Save job');
});

test('preview samples retain disabled applications and never expose sample destinations', function () {
    $job = JobListing::factory()->published()->create(['apply_url' => 'https://carbizjobs.invalid/test']);
    ($this->add)('direct-'.$job->id)->assertOk();
    $this->get($this->url)->assertOk()->assertSee('Applications are disabled')->assertDontSee('Quick Apply')
        ->assertDontSee($job->apply_url)->assertDontSee(route('jobs.out', ['direct', $job->id]));
});
