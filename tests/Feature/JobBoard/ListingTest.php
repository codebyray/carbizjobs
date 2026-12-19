<?php

use App\Enums\EmployerStatus;
use App\Enums\LinkType;
use App\Enums\ListingStatus;
use App\Enums\PayBasis;
use App\Enums\Workplace;
use App\Models\Employer;
use App\Models\ExternalJob;
use App\Models\JobListing;
use App\Models\JobSource;
use App\Models\User;
use Database\Seeders\JobTaxonomySeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->freezeSecond();
    $this->seed(JobTaxonomySeeder::class);
    DB::table('states')->insert(['code' => 'CA', 'name' => 'California']);
    DB::table('zip_codes')->insert(['code' => '92555', 'state_code' => 'CA', 'city' => 'Moreno Valley', 'aliases' => '[]']);
});

test('a free listing belongs to its employer and cannot acquire privileged fields through fill', function () {
    $user = User::factory()->create();
    $employer = $user->employers()->create(['name' => 'Valley Motors', 'status' => 'active']);
    expect($employer->status)->toBe(EmployerStatus::Pending);

    $job = $employer->jobListings()->create([
        'job_category_id' => DB::table('job_categories')->where('slug', 'automotive-technician')->value('id'),
        'employment_type_id' => DB::table('employment_types')->where('slug', 'full-time')->value('id'),
        'title' => 'Automotive Technician',
        'link_type' => 'details',
        'apply_url' => 'https://example.com/description',
        'workplace' => 'remote',
        'eligible_states' => ['CA'],
        'pay_basis' => 'hourly',
        'pay_min_cents' => 2550,
        'status' => 'published',
        'published_at' => now(),
        'reviewed_by' => $user->id,
    ]);

    expect($job->status)->toBe(ListingStatus::Draft)
        ->and($job->published_at)->toBeNull()
        ->and($job->reviewed_by)->toBeNull()
        ->and($job->workplace)->toBe(Workplace::Remote)
        ->and($job->fresh()->eligible_states)->toBe(['CA'])
        ->and($job->link_type)->toBe(LinkType::Details)
        ->and($job->pay_basis)->toBe(PayBasis::Hourly)
        ->and($job->orders()->count())->toBe(0)
        ->and($user->jobListings()->sole()->is($job))->toBeTrue()
        ->and($job->category->department->jobListings()->sole()->is($job))->toBeTrue()
        ->and($job->employmentType->slug)->toBe('full-time');
});

test('publication starts a thirty day term without extending it on ordinary edits', function () {
    $job = JobListing::factory()->create();
    $job->status = ListingStatus::Pending;
    $job->save();
    expect(JobListing::visible()->exists())->toBeFalse();

    $this->travel(2)->days();
    $job->status = ListingStatus::Published;
    $job->save();
    expect($job->published_at->equalTo(now()))->toBeTrue()
        ->and($job->expires_at->equalTo(now()->addDays(30)))->toBeTrue();

    $this->travel(29)->days();
    $job->update(['summary' => 'Updated description']);
    expect(JobListing::visible()->sole()->is($job))->toBeTrue();

    $this->travel(1)->day();
    expect(JobListing::visible()->exists())->toBeFalse();
});

test('visibility excludes unpublished, future, removed and suspended listings', function () {
    foreach (ListingStatus::cases() as $status) {
        if ($status !== ListingStatus::Published) {
            JobListing::factory()->create(['status' => $status, 'published_at' => now(), 'expires_at' => now()->addDay()]);
        }
    }
    JobListing::factory()->published()->create(['published_at' => now()->addHour()]);
    JobListing::factory()->published()->create()->delete();

    $job = JobListing::factory()->published()->create();
    expect(JobListing::visible()->sole()->is($job))->toBeTrue();

    $job->employer->status = EmployerStatus::Suspended;
    $job->employer->save();
    expect(JobListing::visible()->exists())->toBeFalse();

    $job->employer->status = EmployerStatus::Active;
    $job->employer->save();
    $job->employer->delete();
    expect(JobListing::visible()->exists())->toBeFalse();
});

test('confidential jobs suppress employer name and logo', function () {
    $employer = Employer::factory()->active()->create(['logo_path' => 'logo.png']);
    $job = JobListing::factory()->for($employer)->create(['is_confidential' => true]);

    expect($job->publicCompanyName())->toBe('Confidential')
        ->and($job->publicLogoPath())->toBeNull();
});

test('invalid job data cannot be saved', function (array $attributes) {
    expect(fn () => JobListing::factory()->create($attributes))->toThrow(ValidationException::class);
})->with([
    'unsupported state for remote hiring' => [['workplace' => 'remote', 'eligible_states' => ['XX']]],
    'state restrictions for onsite job' => [['eligible_states' => ['CA']]],
    'unsafe link' => [['apply_url' => 'javascript:alert(1)']],
    'location missing for onsite' => [['zip_code' => null, 'state_code' => null]],
    'reversed compensation range' => [['pay_min_cents' => 3000, 'pay_max_cents' => 2500]],
    'reversed publication window' => [['published_at' => '2026-06-02', 'expires_at' => '2026-06-01']],
]);

test('external matches yield to live direct listings and respect provider status and expiration', function () {
    $external = ExternalJob::factory()->create(['deduplication_key' => 'job-123']);
    expect(ExternalJob::visible()->exists())->toBeFalse();

    $external->source->is_enabled = true;
    $external->source->save();
    $other = ExternalJob::factory()->for($external->source, 'source')->create();
    $job = JobListing::factory()->published()->create(['deduplication_key' => 'job-123']);
    expect(ExternalJob::visible()->sole()->is($other))->toBeTrue();

    $job->delete();
    expect(ExternalJob::visible()->count())->toBe(2);
    $external->withdrawn_at = now();
    $external->save();
    expect(ExternalJob::visible()->sole()->is($other))->toBeTrue();

    $this->travel(7)->days();
    expect(ExternalJob::visible()->exists())->toBeFalse();
});

test('provider identifiers are unique within each source', function () {
    $source = JobSource::factory()->create();
    ExternalJob::factory()->create(['external_id' => '123']);
    ExternalJob::factory()->for($source, 'source')->create(['external_id' => '123']);

    expect(fn () => ExternalJob::factory()->for($source, 'source')->create(['external_id' => '123']))
        ->toThrow(QueryException::class);
});
