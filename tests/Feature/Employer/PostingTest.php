<?php

use App\Enums\EmployerStatus;
use App\Enums\ListingStatus;
use App\Models\Employer;
use App\Models\EmploymentType;
use App\Models\JobCategory;
use App\Models\JobListing;
use App\Models\State;
use App\Models\User;
use App\Models\ZipCode;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->freezeSecond();
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    State::insert(['code' => 'CA', 'name' => 'California']);
    ZipCode::insert(['code' => '92555', 'state_code' => 'CA', 'city' => 'Moreno Valley', 'aliases' => '[]']);
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->fields = [
        'title' => 'Used Car Technician',
        'job_category_id' => JobCategory::first()->id,
        'employment_type_id' => EmploymentType::first()->id,
        'workplace' => 'onsite', 'zip_code' => '92555',
        'link_type' => 'details', 'apply_url' => 'https://example.com/jobs/10',
    ];
});

test('only verified employers can access the posting workflow', function () {
    $this->get(route('employer.listings.create'))->assertRedirect(route('login'));
    $this->actingAs(User::factory()->unverified()->create()->assignRole('employer'))
        ->get(route('employer.listings.create'))->assertRedirect(route('verification.notice'));

    foreach (['candidate', 'admin'] as $role) {
        $this->actingAs(User::factory()->create()->assignRole($role));
        $this->get(route('employer.companies.index'))->assertForbidden();
        $this->post(route('employer.companies.store'), ['name' => 'New shop'])->assertForbidden();
        $this->post(route('employer.listings.store'), $this->fields)->assertForbidden();
    }
    $this->assertDatabaseCount('employers', 0);
});

test('first posting creates an owned company with an optional logo and verified ZIP', function () {
    Storage::fake('public');
    $this->actingAs($this->owner);
    $this->get(route('home'))->assertOk()->assertSee(route('employer.listings.create'));
    $this->get(route('dashboard'))->assertOk()->assertSee('Post your first job');
    $this->get(route('employer.listings.create'))->assertRedirect(route('employer.companies.create', ['posting' => 1]));
    $this->get(route('employer.companies.create', ['posting' => 1]))->assertOk()->assertSee('Save and continue');
    $this->getJson(route('employer.location', '92555'))->assertExactJson(['city' => 'Moreno Valley', 'state_code' => 'CA']);
    $this->getJson(route('employer.location', '00000'))->assertNotFound();
    $this->post(route('employer.companies.store'), [
        'name' => 'Pacific Used Cars', 'zip_code' => '92555', 'city' => 'Other', 'posting' => '1',
        'status' => 'active', 'user_id' => 999, 'logo' => UploadedFile::fake()->image('logo.png'),
    ])->assertSessionHasNoErrors()->assertRedirect(route('employer.listings.create', ['company' => $this->owner->employers()->sole()->id]));
    $company = $this->owner->employers()->sole();
    expect($company->status)->toBe(EmployerStatus::Pending)->and($company->city)->toBe('Moreno Valley');
    Storage::disk('public')->assertExists($company->logo_path);
    $this->get(route('employer.companies.index'))->assertOk()->assertSee($company->logoUrl());
    $this->get(route('employer.companies.edit', $company))->assertOk();
    $this->get(route('employer.listings.create'))->assertOk()->assertSee($company->name)->assertSee('Save draft');
    $company->forceFill(['status' => 'active'])->save();
    $this->put(route('employer.companies.update', $company), ['name' => 'Pacific Auto', 'remove_logo' => 1])
        ->assertRedirect(route('employer.companies.index'));
    Storage::disk('public')->assertMissing($company->logo_path);
    expect($company->refresh()->status)->toBe(EmployerStatus::Pending)->and($company->logo_path)->toBeNull();
});

test('free drafts preview privately, submit for review and can be withdrawn and revised', function () {
    $this->actingAs($this->owner);
    $company = Employer::factory()->for($this->owner)->create(['name' => 'Secret Auto', 'logo_path' => 'company-logos/private.png']);
    $payload = $this->fields + [
        'employer_id' => $company->id, 'pay_basis' => 'hourly', 'minimum' => '19.99', 'maximum' => '25.5',
        'is_confidential' => '1', 'status' => 'published', 'published_at' => now(), 'reviewed_by' => 10,
        'state_code' => 'NY', 'featured' => 1, 'summary' => '<script>alert(1)</script>',
    ];
    $response = $this->post(route('employer.listings.store'), $payload)->assertSessionHasNoErrors();
    $job = JobListing::sole();
    $response->assertRedirect(route('employer.listings.show', $job));
    expect($job->status)->toBe(ListingStatus::Draft)->and($job->published_at)->toBeNull()
        ->and($job->reviewed_by)->toBeNull()->and($job->city)->toBe('Moreno Valley')->and($job->state_code)->toBe('CA')
        ->and($job->pay_min_cents)->toBe(1999)->and($job->pay_max_cents)->toBe(2550);
    $this->get(route('employer.listings.show', $job))->assertOk()->assertSee('Confidential')
        ->assertDontSee('Secret Auto')->assertDontSee('private.png')->assertSee('View job details')
        ->assertSee($payload['apply_url'])->assertSee('$19.99')->assertSee('Submit for review')
        ->assertDontSee('<script>alert(1)</script>', false);
    $this->post(route('employer.listings.submit', $job))->assertRedirect(route('dashboard'));
    expect($job->refresh()->status)->toBe(ListingStatus::Pending)->and($job->submitted_at)->not->toBeNull()
        ->and($job->expires_at)->toBeNull()->and($job->orders()->count())->toBe(0)
        ->and($job->clicks()->count())->toBe(0)->and(JobListing::visible()->exists())->toBeFalse();
    $this->get(route('home'))->assertDontSee($job->title);
    $this->get(route('employer.listings.show', $job))->assertOk()->assertSee('Withdraw submission');
    $this->post(route('employer.listings.submit', $job))->assertForbidden();
    $this->put(route('employer.listings.update', $job), $payload)->assertForbidden();
    $this->delete(route('employer.listings.destroy', $job))->assertForbidden();
    $this->post(route('employer.listings.unpublish', $job))->assertRedirect();
    expect($job->refresh()->status)->toBe(ListingStatus::Draft)->and($job->submitted_at)->toBeNull();
    $this->get(route('employer.listings.edit', $job))->assertOk()->assertSee('19.99');
    $this->put(route('employer.listings.update', $job), [
        'workplace' => 'remote', 'eligible_states' => ['CA'], 'link_type' => 'apply', 'employer_id' => $company->id,
    ] + $this->fields)->assertRedirect(route('employer.listings.show', $job));
    expect($job->refresh()->eligible_states)->toBe(['CA'])->and($job->zip_code)->toBeNull()
        ->and($job->state_code)->toBeNull()->and($job->pay_min_cents)->toBeNull()->and($job->is_confidential)->toBeFalse();
    $this->get(route('employer.listings.show', $job))->assertSee('Remote · CA')->assertSee('Apply now');
    $this->delete(route('employer.listings.destroy', $job))->assertRedirect(route('dashboard'));
    $this->assertSoftDeleted($job);
});

test('jobs and company profiles are private to their owners', function () {
    $this->actingAs($this->owner);
    $other = JobListing::factory()->create();
    $this->get(route('dashboard'))->assertDontSee($other->title);
    $this->get(route('employer.companies.edit', $other->employer))->assertForbidden();
    $this->put(route('employer.companies.update', $other->employer), ['name' => 'Another'])->assertForbidden();
    $this->post(route('employer.listings.store'), $this->fields + ['employer_id' => $other->employer_id])
        ->assertSessionHasErrors('employer_id');
    $this->get(route('employer.listings.show', $other))->assertForbidden();
    $this->get(route('employer.listings.edit', $other))->assertForbidden();
    $this->put(route('employer.listings.update', $other), $this->fields)->assertForbidden();
    $this->post(route('employer.listings.submit', $other))->assertForbidden();
    $this->delete(route('employer.listings.destroy', $other))->assertForbidden();
    $other->forceFill(['status' => 'published'])->save();
    $this->post(route('employer.listings.unpublish', $other))->assertForbidden();
    expect(JobListing::visible()->sole()->is($other))->toBeTrue();
});

test('dashboard distinguishes expired jobs and requires closing a live job before resubmission', function () {
    $this->actingAs($this->owner);
    $company = Employer::factory()->active()->for($this->owner)->create();
    $job = JobListing::factory()->published()->for($company)->create();
    $expired = JobListing::factory()->published()->for($company)->create(['title' => 'Past vacancy', 'published_at' => now()->subDays(31)]);
    $this->get(route('dashboard', ['status' => 'expired']))->assertOk()->assertSee($expired->title)->assertDontSee($job->title);
    $this->get(route('dashboard', ['status' => 'published']))->assertOk()->assertDontSee($expired->title)->assertSee($job->title)
        ->assertViewHas('counts', fn ($counts) => $counts['published'] === 1 && $counts['expired'] === 1);
    $this->get(route('employer.listings.edit', $expired))->assertOk();
    $this->get(route('employer.listings.edit', $job))->assertForbidden();
    $this->delete(route('employer.listings.destroy', $job))->assertForbidden();
    $this->post(route('employer.listings.unpublish', $job))->assertRedirect();
    expect($job->refresh()->status)->toBe(ListingStatus::Archived)->and(JobListing::visible()->exists())->toBeFalse();
    $this->put(route('employer.listings.update', $job), $this->fields + ['employer_id' => $company->id])->assertRedirect();
    expect($job->refresh()->status)->toBe(ListingStatus::Draft)->and($job->published_at)->toBeNull()->and($job->expires_at)->toBeNull();
    $this->post(route('employer.listings.submit', $job))->assertRedirect();
    expect($job->refresh()->status)->toBe(ListingStatus::Pending);
});

test('posting requires a public link, valid US location, current category and sensible pay range', function () {
    $this->actingAs($this->owner);
    $company = Employer::factory()->for($this->owner)->create();
    $fields = $this->fields + ['employer_id' => $company->id];
    foreach (['javascript:foo', 'https://localhost', 'http://127.0.0.1', 'https://user:pw@example.com', 'https://carbizjobs.invalid'] as $url) {
        $this->post(route('employer.listings.store'), ['apply_url' => $url] + $fields)->assertSessionHasErrors('apply_url');
    }
    $this->post(route('employer.listings.store'), ['workplace' => 'remote', 'eligible_states' => ['XX']] + $fields)
        ->assertSessionHasErrors('eligible_states.0');
    JobCategory::whereKey($fields['job_category_id'])->update(['is_active' => false]);
    $this->post(route('employer.listings.store'), [
        'zip_code' => '00000', 'minimum' => '20', 'maximum' => '15',
    ] + $fields)->assertSessionHasErrors(['zip_code', 'maximum', 'pay_basis', 'job_category_id']);
    $this->assertDatabaseCount('job_listings', 0);
});

test('review feedback can be addressed but suspended companies cannot submit or change branding', function () {
    $this->actingAs($this->owner);
    $company = Employer::factory()->for($this->owner)->create();
    $job = JobListing::factory()->for($company)->create(['status' => 'rejected', 'review_notes' => 'Correct the job location.']);
    $this->get(route('employer.listings.show', $job))->assertSee('Correct the job location.');
    $this->post(route('employer.listings.submit', $job))->assertForbidden();
    $this->put(route('employer.listings.update', $job), $this->fields + ['employer_id' => $company->id])->assertRedirect();
    expect($job->refresh()->review_notes)->toBeNull();
    $company->forceFill(['status' => EmployerStatus::Suspended])->save();
    $this->post(route('employer.listings.submit', $job))->assertForbidden();
    $this->get(route('employer.listings.edit', $job))->assertForbidden();
    $this->put(route('employer.companies.update', $company), ['name' => 'Another'])->assertForbidden();
});

test('company review immediately hides published jobs and removes them from the live total', function () {
    $this->actingAs($this->owner);
    $company = Employer::factory()->active()->for($this->owner)->create();
    $job = JobListing::factory()->for($company)->published()->create(['title' => 'Overnight diagnostic lead']);
    $this->get(route('dashboard'))->assertViewHas('liveCount', 1);
    $this->get(route('home'))->assertSee($job->title);
    $this->put(route('employer.companies.update', $company), ['name' => 'Updated Auto Group'])->assertRedirect();
    $this->get(route('dashboard'))->assertViewHas('liveCount', 0)->assertSee('Hidden pending company approval');
    $this->get(route('home'))->assertDontSee($job->title);
    $this->get(route('jobs.out', ['direct', $job->id]))->assertNotFound();
});

test('a disabled category cannot be submitted from an older draft', function () {
    $this->actingAs($this->owner);
    $job = JobListing::factory()->for(Employer::factory()->for($this->owner))->create();
    $job->category->forceFill(['is_active' => false])->save();
    $this->from(route('employer.listings.show', $job))->post(route('employer.listings.submit', $job))
        ->assertRedirect(route('employer.listings.show', $job))->assertSessionHasErrors('category');
    expect($job->refresh()->status)->toBe(ListingStatus::Draft);
});

test('hiring filters combine search and live visibility without including jobs from other owners', function () {
    $company = Employer::factory()->active()->for($this->owner)->create(['name' => 'Silver City Motors']);
    $live = JobListing::factory()->published()->for($company)->create(['title' => 'Transmission specialist']);
    $draft = JobListing::factory()->for($company)->create(['title' => 'Transmission apprentice']);
    $pending = Employer::factory()->for($this->owner)->create(['name' => 'Silver City Trucks']);
    JobListing::factory()->published()->for($pending)->create(['title' => 'Transmission mechanic']);
    JobListing::factory()->published()->create(['title' => 'Transmission foreman']);

    $this->actingAs($this->owner);
    foreach (['transmission', 'Silver City', 'Moreno Valley'] as $search) {
        $this->get(route('dashboard', ['status' => 'live', 'q' => $search]))->assertOk()
            ->assertViewHas('liveCount', 1)
            ->assertViewHas('listings', fn ($jobs) => $jobs->total() === 1 && $jobs->first()->is($live))
            ->assertViewHas('counts', fn ($counts) => $counts->sum() === 3);
    }
    $this->get(route('dashboard', ['status' => 'draft', 'q' => 'Silver City']))->assertOk()
        ->assertSee($draft->title)->assertDontSee($live->title);
    $this->get(route('dashboard', ['q' => 'unmatched']))->assertOk()->assertSee('No jobs in this view')->assertSee('Reset');
});
