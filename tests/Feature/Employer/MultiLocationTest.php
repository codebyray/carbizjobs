<?php

use App\Enums\ListingStatus;
use App\Models\Employer;
use App\Models\EmploymentType;
use App\Models\JobCategory;
use App\Models\JobListing;
use App\Models\PlatformSetting;
use App\Models\State;
use App\Models\User;
use App\Models\ZipCode;
use App\Support\JobPosting;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->freezeSecond();
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    State::insert([['code' => 'CA', 'name' => 'California'], ['code' => 'MA', 'name' => 'Massachusetts']]);
    ZipCode::insert([
        ['code' => '92555', 'state_code' => 'CA', 'city' => 'Moreno Valley', 'aliases' => '[]'],
        ['code' => '92553', 'state_code' => 'CA', 'city' => 'Moreno Valley', 'aliases' => '[]'],
        ['code' => '92554', 'state_code' => 'CA', 'city' => 'MORENO-VALLEY', 'aliases' => '[]'],
        ['code' => '02108', 'state_code' => 'MA', 'city' => 'Boston', 'aliases' => '[]'],
        ['code' => '90210', 'state_code' => 'CA', 'city' => 'Beverly Hills', 'aliases' => '[]'],
    ]);
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->company = Employer::factory()->active()->for($this->owner)->create();
    $this->actingAs($this->owner);
    $this->store = route('employer.listings.store');
    $this->fields = [
        'employer_id' => $this->company->id, 'title' => 'Service Advisor',
        'job_category_id' => JobCategory::whereSlug('service-advisor')->sole()->id,
        'employment_type_id' => EmploymentType::whereSlug('full-time')->sole()->id,
        'description' => 'Review and explain repair orders.', 'benefits' => 'Paid training',
        'zip_code' => '92555', 'workplace' => 'hybrid',
        'minimum' => '21.25', 'maximum' => '32', 'pay_basis' => 'hourly',
        'link_type' => 'onsite', 'application_questions' => ['What shifts can you work?'],
    ];
});

test('multiple cities create linked private drafts with independent submission, search metadata and applications', function () {
    $response = $this->post($this->store, $this->fields + [
        'vehicle_brands' => 'Ford, Lincoln', 'experience_years' => 2, 'work_schedule' => 'day',
        'additional_zip_codes' => ['02108', '90210'], 'location_group_id' => 'forged',
        'status' => 'published', 'city' => 'Fake', 'is_confidential' => 1,
    ])->assertSessionHasNoErrors();
    $jobs = $this->company->jobListings()->orderBy('id')->get();
    expect($jobs)->toHaveCount(3);
    [$primary, $boston, $third] = $jobs;
    $response->assertRedirect(route('employer.listings.show', $primary))->assertSessionHas('notice');
    expect($primary->location_group_id)->not->toBeNull()->not->toBe('forged')
        ->and($jobs->pluck('location_group_id')->unique())->toHaveCount(1)
        ->and($jobs->pluck('deduplication_key')->unique())->toHaveCount(3)
        ->and($jobs->pluck('slug')->unique())->toHaveCount(3)
        ->and($boston->zip_code)->toBe('02108')->and($boston->city)->toBe('Boston')
        ->and($boston->state_code)->toBe('MA')->and($boston->pay_min_cents)->toBe(2125)
        ->and($boston->application_questions)->toBe($this->fields['application_questions'])
        ->and($third->vehicle_brands)->toBe(['Ford', 'Lincoln'])->and($boston->experience_years)->toBe(2)
        ->and($third->is_confidential)->toBeTrue()->and($third->benefits)->toBe('Paid training')
        ->and(JobListing::visible()->count())->toBe(0);
    $this->get(route('employer.listings.show', $primary))->assertOk()
        ->assertSee('Job locations')->assertSee('Boston, MA 02108')->assertSee(route('employer.listings.show', $boston));
    $this->get(route('dashboard'))->assertOk()->assertSee('3 locations');
    $this->post(route('employer.listings.submit', $boston))->assertSessionHasNoErrors();
    expect($boston->refresh()->status)->toBe(ListingStatus::Pending)
        ->and($primary->refresh()->status)->toBe(ListingStatus::Draft);
    $boston->forceFill(['status' => ListingStatus::Published])->save();
    $this->get($boston->publicUrl())->assertOk()->assertSee('At least 2 years')->assertSee('Day shift')->assertSee('Ford, Lincoln');
    $this->get(route('jobs.index'))->assertOk()->assertSee('Ford, Lincoln');
    expect(JobPosting::forListing($boston)['description'])->toContain('Ford, Lincoln');
    expect(JobPosting::forListing($boston)['jobLocation']['address']['postalCode'])->toBe('02108')
        ->and($boston->publicUrl())->toContain('service-advisor-boston-ma')
        ->and(JobListing::visible()->sole()->id)->toBe($boston->id);
    $this->get($boston->publicUrl())->assertOk()->assertDontSee('Beverly Hills')->assertDontSee($boston->location_group_id);
    $this->assertDatabaseCount('job_orders', 0);
});

test('unknown, repeated, oversized or remote sets never leave partial drafts', function () {
    foreach ([['02108', '00000'], ['02108', '02108'], ['92553'], ['92554'], ['92555'], ['2108'], [''], array_fill(0, 10, '02108')] as $codes) {
        $this->post($this->store, ['additional_zip_codes' => $codes] + $this->fields)->assertSessionHasErrors();
    }
    $this->post($this->store, ['workplace' => 'remote', 'additional_zip_codes' => ['02108']] + $this->fields)
        ->assertSessionHasErrors('additional_zip_codes');
    $this->assertDatabaseCount('job_listings', 0);
    $this->post($this->store, ['workplace' => 'remote', 'eligible_states' => ['MA']] + $this->fields)->assertSessionHasNoErrors();
    $remote = JobListing::sole();
    expect($remote->location_group_id)->toBeNull()->and($remote->eligible_states)->toBe(['MA']);
    $this->post(route('employer.listings.locations', $remote), ['additional_zip_codes' => ['90210']])->assertForbidden();
});

test('replays and existing company openings block the entire set without affecting other companies', function () {
    $other = Employer::factory()->active()->create();
    JobListing::factory()->for($other)->create(['title' => 'Service Advisor']);
    $existing = JobListing::factory()->for($this->company)->published()->create(['title' => 'Service Advisor']);
    $data = ['additional_zip_codes' => ['02108']] + $this->fields;
    $this->post($this->store, $data)->assertSessionHasErrors('zip_code');
    $this->assertDatabaseCount('job_listings', 2);
    $existing->forceFill(['status' => ListingStatus::Archived])->save();
    $this->post($this->store, $data)->assertSessionHasNoErrors();
    $this->post($this->store, $data)->assertSessionHasErrors();
    $this->assertDatabaseCount('job_listings', 4);
});

test('an owner can expand an existing live job without transferring publication, orders or review data', function () {
    $source = JobListing::factory()->for($this->company)->published()->create(['review_notes' => 'Internal note']);
    $updated = $source->updated_at;
    $expiry = $source->expires_at;
    $this->travel(2)->hours();
    $this->post(route('employer.listings.locations', $source), [
        'additional_zip_codes' => ['02108'], 'title' => 'Spoof', 'status' => 'published',
    ])->assertSessionHasNoErrors();
    $draft = $this->company->jobListings()->where('zip_code', '02108')->sole();
    expect($source->refresh()->location_group_id)->not->toBeNull()
        ->and($source->updated_at->equalTo($updated))->toBeTrue()
        ->and($source->expires_at->equalTo($expiry))->toBeTrue()
        ->and($source->status)->toBe(ListingStatus::Published)
        ->and($draft->status)->toBe(ListingStatus::Draft)->and($draft->published_at)->toBeNull()
        ->and($draft->expires_at)->toBeNull()->and($draft->review_notes)->toBeNull()
        ->and($draft->location_group_id)->toBe($source->location_group_id)
        ->and($draft->title)->toBe($source->title)->and($draft->apply_url)->toBe($source->apply_url);
    $this->post(route('employer.listings.locations', $draft), ['additional_zip_codes' => ['90210']])->assertSessionHasNoErrors();
    $this->post(route('employer.listings.locations', $source), ['additional_zip_codes' => ['90210']])->assertSessionHasErrors();
    $this->post(route('employer.listings.duplicate', $draft))->assertSessionHasNoErrors();
    expect(JobListing::whereNotNull('location_group_id')->count())->toBe(3)
        ->and(JobListing::whereNull('location_group_id')->count())->toBe(1);
});

test('editing a location is isolated, rejects collisions and detaches a remote conversion', function () {
    $this->post($this->store, ['additional_zip_codes' => ['02108']] + $this->fields)->assertSessionHasNoErrors();
    [$first, $second] = JobListing::orderBy('id')->get();
    $url = route('employer.listings.update', $first);
    $this->put($url, ['additional_zip_codes' => ['90210']] + $this->fields)->assertSessionHasErrors('additional_zip_codes');
    $this->put($url, ['zip_code' => '02108'] + $this->fields)->assertSessionHasErrors('zip_code');
    $this->put($url, ['zip_code' => '90210', 'minimum' => '27.00'] + $this->fields)->assertSessionHasNoErrors();
    expect($first->refresh()->city)->toBe('Beverly Hills')->and($second->refresh()->pay_min_cents)->toBe(2125);
    $this->put($url, ['workplace' => 'remote'] + $this->fields)->assertSessionHasNoErrors();
    expect($first->refresh()->location_group_id)->toBeNull()->and($first->zip_code)->toBeNull();
    $this->get(route('employer.listings.show', $second))->assertDontSee(route('employer.listings.show', $first));
    $this->get(route('dashboard'))->assertOk()->assertDontSee('2 locations');
});

test('ten cities fit and removing a draft frees a place without changing other listings', function () {
    $codes = [];
    foreach (range(1, 10) as $i) {
        $codes[] = $code = (string) (91000 + $i);
        ZipCode::insert(['code' => $code, 'state_code' => 'CA', 'city' => 'City '.$i, 'aliases' => '[]']);
    }
    $this->post($this->store, $this->fields + ['additional_zip_codes' => array_slice($codes, 0, 9)])
        ->assertSessionHasNoErrors();
    $job = $this->company->jobListings()->oldest('id')->first();
    $url = route('employer.listings.locations', $job);
    $this->post($url, ['additional_zip_codes' => [$codes[9]]])->assertSessionHasErrors('additional_zip_codes');
    expect($job->locationListings()->count())->toBe(10);
    $this->delete(route('employer.listings.destroy', $job->locationListings()->latest('id')->first()))->assertRedirect();
    $this->post($url, ['additional_zip_codes' => [$codes[9]]])->assertSessionHasNoErrors();
    expect($job->locationListings()->count())->toBe(10);
});

test('other owners, candidates, suspended companies and paused posting cannot expand a job', function () {
    $source = JobListing::factory()->for($this->company)->create();
    $url = route('employer.listings.locations', $source);
    $data = ['additional_zip_codes' => ['02108']];
    foreach (['candidate', 'employer'] as $role) {
        $this->actingAs(User::factory()->create()->assignRole($role))->post($url, $data)->assertForbidden();
    }
    $this->actingAs($this->owner);
    $this->company->forceFill(['status' => 'suspended'])->save();
    $this->post($url, $data)->assertForbidden();
    $this->company->forceFill(['status' => 'active'])->save();
    PlatformSetting::findOrFail(1)->forceFill(['options' => ['posting' => false]])->save();
    $this->post($url, $data)->assertForbidden();
    $this->post($this->store, $data + $this->fields)->assertForbidden();
    expect(JobListing::sole()->location_group_id)->toBeNull();
});
