<?php

use App\Models\Department;
use App\Models\EmploymentType;
use App\Models\ExternalJob;
use App\Models\JobCategory;
use App\Models\JobListing;
use App\Models\State;
use App\Models\ZipCode;
use Database\Seeders\JobBoardSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Schema;

test('the board seed is repeatable and does not replace queue jobs or create accounts', function () {
    $this->seed(JobBoardSeeder::class);

    $category = JobCategory::where('slug', 'automotive-technician')->sole();
    $category->is_active = false;
    $category->save();
    $this->seed(JobBoardSeeder::class);

    expect(Schema::hasColumn('jobs', 'payload'))->toBeTrue()
        ->and(Department::count())->toBe(14)
        ->and(JobCategory::count())->toBe(35)
        ->and($category->fresh()->is_active)->toBeFalse()
        ->and($category->department->slug)->toBe('technicians')
        ->and(EmploymentType::count())->toBe(6)
        ->and(State::count())->toBe(51)
        ->and(State::findOrFail('DC')->name)->toBe('District of Columbia')
        ->and(State::find('PR'))->toBeNull()
        ->and(ZipCode::count())->toBe(40871)
        ->and(ZipCode::findOrFail('00501')->state->code)->toBe('NY')
        ->and(ZipCode::findOrFail('08088')->aliases)->toContain('Shamong')
        ->and(ZipCode::findOrFail('11437')->latitude)->toBeNull();

    $this->assertDatabaseCount('users', 0);
    $this->assertDatabaseCount('job_listings', 0);
    $this->assertDatabaseCount('external_jobs', 0);
    $this->assertDatabaseCount('job_sources', 0);
});

test('real ZIP and state pairs constrain direct and partner listings', function () {
    $this->seed(JobBoardSeeder::class);
    $job = JobListing::factory()->create();
    $external = ExternalJob::factory()->create();

    expect($job->zipCode->city)->toBe('Moreno Valley')
        ->and($job->state->name)->toBe('California')
        ->and($external->zipCode->state->code)->toBe('CA');

    $external->state_code = 'NY';
    expect(fn () => $external->save())->toThrow(QueryException::class);
});
