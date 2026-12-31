<?php

use App\Enums\BusinessType;
use App\Enums\EmployerStatus;
use App\Enums\ListingStatus;
use App\Enums\PromotionType;
use App\Models\Employer;
use App\Models\EmploymentType;
use App\Models\JobCategory;
use App\Models\JobListing;
use App\Models\State;
use App\Models\User;
use App\Models\ZipCode;
use App\Services\ListingInsights;
use App\Support\EmployerQuality;
use App\Support\JobPosting;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->freezeSecond();
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    State::insert(['code' => 'CA', 'name' => 'California']);
    ZipCode::insert(['code' => '92555', 'state_code' => 'CA', 'city' => 'Moreno Valley', 'aliases' => '[]']);
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->company = Employer::factory()->for($this->owner)->active()->create();
    $this->actingAs($this->owner);
    $this->fields = [
        'employer_id' => $this->company->id, 'title' => 'Used Car Technician',
        'job_category_id' => JobCategory::first()->id, 'employment_type_id' => EmploymentType::first()->id,
        'workplace' => 'onsite', 'zip_code' => '92555',
        'link_type' => 'details', 'apply_url' => 'https://example.com/jobs/10',
    ];
    $this->details = [
        'summary' => 'Join our busy team repairing late-model used cars.',
        'description' => trim(str_repeat('Maintain and repair customer vehicles. ', 8)),
        'pay_basis' => 'hourly', 'benefits' => "Paid ASE training\nTool allowance",
    ];
    $this->published = fn () => JobListing::factory()->for($this->company)->published()->create(
        $this->details + ['published_at' => now()->subDays(15), 'pay_min_cents' => 2700]
    );
    $this->record = function (JobListing $job, string $event, int $count, int $daysAgo = 2) {
        DB::table('listing_events')->insert(array_map(fn () => [
            'job_listing_id' => $job->id, 'event' => $event, 'visitor_id' => (string) Str::uuid(),
            'source' => 'search', 'created_at' => now()->subDays($daysAgo),
        ], range(1, $count)));
    };
    config(['promotions.stripe_secret' => 'sk_test_mock', 'promotions.webhook_secret' => 'whsec_mock']);
});

test('the minimal free job can be submitted with optional improvements outstanding', function () {
    $this->post(route('employer.listings.store'), $this->fields + ['score' => 100])->assertSessionHasNoErrors();
    $job = JobListing::sole();
    $quality = EmployerQuality::listing($job);
    expect($quality->score)->toBe(40)
        ->and(array_keys($quality->missing))->toBe(['pay', 'description', 'summary', 'benefits']);

    $this->get(route('dashboard'))->assertOk()->assertSee('Listing 40% complete');
    $this->get(route('employer.listings.show', $job))->assertOk()->assertSee('Listing quality')
        ->assertSee(route('employer.listings.edit', $job).'#pay')->assertSee('#job-benefits');
    $this->get(route('employer.listings.edit', $job))->assertOk()->assertSee('qualityMeter')->assertSee('name="benefits"', false);
    $this->post(route('employer.listings.submit', $job))->assertRedirect(route('dashboard'));
    expect($job->refresh()->status)->toBe(ListingStatus::Pending);
    $this->assertDatabaseCount('job_orders', 0);
});

test('benefits are validated and copied with the role and cannot expose the confidential company profile', function () {
    $this->company->update(['benefits' => 'Company only perk']);
    $this->post(route('employer.listings.store'), $this->fields + ['benefits' => str_repeat('x', 1501)])
        ->assertSessionHasErrors('benefits');
    $this->post(route('employer.listings.store'), $this->fields + $this->details + ['maximum' => '30.50', 'is_confidential' => 1])
        ->assertSessionHasNoErrors();
    $job = JobListing::sole();
    expect(EmployerQuality::listing($job)->score)->toBe(100);
    $job->forceFill(['status' => ListingStatus::Published, 'published_at' => now(), 'expires_at' => now()->addDays(30)])->save();
    $this->post(route('employer.listings.duplicate', $job))->assertRedirect();
    expect(JobListing::where('status', 'draft')->sole()->benefits)->toBe($this->details['benefits'])
        ->and(JobPosting::forListing($job)['jobBenefits'])->toBe($this->details['benefits']);
    $this->get($job->publicUrl())->assertOk()->assertSee('Paid ASE training')->assertSee('Tool allowance')
        ->assertDontSee('Company only perk')->assertDontSee('Listing quality')->assertDontSee('Optional upgrade ·');
    $job->fill(['description' => str_repeat('one ', 39).'!!!', 'pay_max_cents' => 0, 'benefits' => '  ']);
    expect(EmployerQuality::listing($job)->score)->toBe(50);
});

test('structured incentives count toward benefits only when offered', function () {
    $job = new JobListing(['paid_training' => false, 'experience_years' => 0]);
    expect(EmployerQuality::listing($job)->missing)->toHaveKey('benefits');
    $job->paid_training = true;
    expect(EmployerQuality::listing($job)->missing)->not->toHaveKey('benefits');
    $job->fill(['paid_training' => null, 'tool_allowance' => 500]);
    expect(EmployerQuality::listing($job)->missing)->not->toHaveKey('benefits');
});

test('profile completeness measures public details independently of the job', function () {
    $this->get(route('employer.companies.index'))->assertOk()->assertSee('Profile 20% complete');
    $this->get(route('employer.companies.edit', $this->company))->assertOk()->assertSee('Profile completeness');
    $this->company->forceFill([
        'business_type' => BusinessType::Repair, 'description' => str_repeat('Our shop repairs customer vehicles. ', 4),
        'culture' => 'Mentoring', 'benefits' => 'Training', 'logo_path' => 'logo.png',
        'cover_path' => 'cover.png', 'zip_code' => '92555',
    ]);
    expect(EmployerQuality::company($this->company)->score)->toBe(100);
});

test('only active live jobs with enough history and distinct views get private link advice', function () {
    $job = ($this->published)();
    ($this->record)($job, 'view', 14);
    $repeat = (array) DB::table('listing_events')->first();
    unset($repeat['id']);
    DB::table('listing_events')->insert([...$repeat, 'created_at' => now()->subDays(3)]);
    ($this->record)($job, 'view', 2, 9);
    expect(ListingInsights::forJobs([$job]))->toBeEmpty();
    ($this->record)($job, 'view', 1);
    $show = route('employer.listings.show', $job);
    $analytics = route('employer.analytics', ['listing' => $job->id]);
    $this->get($show)->assertOk()->assertSee('15 unique viewers')->assertDontSee('Optional upgrade ·');
    $this->get(route('dashboard'))->assertOk()->assertSee('No outbound clicks');
    $this->get($analytics)->assertOk()->assertSee('No outbound clicks')->assertSee($show.'#quality');
    $this->actingAs(User::factory()->create()->assignRole('employer'));
    $this->get($show)->assertForbidden();
    $this->get($analytics)->assertNotFound();
    $this->get(route('dashboard'))->assertDontSee('No outbound clicks');

    $job->published_at = now()->subDays(6);
    expect(ListingInsights::forJobs([$job]))->toBeEmpty();
    $job->published_at = now()->subDays(7);
    $job->employer->status = EmployerStatus::Suspended;
    expect(ListingInsights::forJobs([$job]))->toBeEmpty();
    $job->employer->status = EmployerStatus::Active;
    $job->status = ListingStatus::Archived;
    expect(ListingInsights::forJobs([$job]))->toBeEmpty();
    $job->status = ListingStatus::Published;
    ($this->record)($job, 'click', 1);
    expect(ListingInsights::forJobs([$job]))->toBeEmpty();
});

test('low visibility suggests highlighting only when the job and checkout are ready', function () {
    config(['promotions.prices.highlighted' => 1200]);
    $job = ($this->published)();
    $show = route('employer.listings.show', $job);
    ($this->record)($job, 'impression', 49);
    ($this->record)($job, 'view', 2);
    expect(ListingInsights::forJobs([$job]))->toBeEmpty();
    ($this->record)($job, 'impression', 1);
    $this->get($show)->assertOk()->assertSee('Few listing views')->assertSee('Optional upgrade · Highlighted for $12');
    $job->update(['description' => null]);
    $this->get($show)->assertSee('Few listing views')->assertDontSee('Optional upgrade ·');
    $job->forceFill(['description' => $this->details['description'], 'expires_at' => now()->addDays(2)])->save();
    $this->get($show)->assertDontSee('Optional upgrade ·');
    $job->forceFill(['expires_at' => now()->addDays(10)])->save();
    config(['promotions.stripe_secret' => '']);
    $this->get($show)->assertDontSee('Optional upgrade ·');
    ($this->record)($job, 'view', 1);
    expect(ListingInsights::forJobs([$job]))->toBeEmpty();
    $this->assertDatabaseCount('job_orders', 0);
});

test('a sustained drop in impressions uses two full weeks of data and considers recent clicks', function (int $clicks, PromotionType $type) {
    $job = ($this->published)();
    ($this->record)($job, 'impression', 40, 10);
    ($this->record)($job, 'impression', 20);
    ($this->record)($job, 'click', $clicks);
    $this->get(route('employer.listings.show', $job))->assertOk()->assertSee('Visibility down')
        ->assertSee('Impressions fell from 40')->assertViewHas('suggested', $type);
    $job->published_at = now()->subDays(13);
    expect(ListingInsights::forJobs([$job]))->toBeEmpty();
    $this->assertDatabaseCount('job_orders', 0);
})->with([[4, PromotionType::Bump], [5, PromotionType::Featured]]);
