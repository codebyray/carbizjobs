<?php

namespace Database\Factories;

use App\Enums\ListingStatus;
use App\Models\Employer;
use App\Models\EmploymentType;
use App\Models\JobCategory;
use App\Models\JobListing;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<JobListing> */
class JobListingFactory extends Factory
{
    public function definition(): array
    {
        return [
            'employer_id' => Employer::factory()->active(),
            'job_category_id' => fn () => JobCategory::where('slug', 'automotive-technician')->sole()->id,
            'employment_type_id' => fn () => EmploymentType::where('slug', 'full-time')->sole()->id,
            'title' => 'Automotive Technician',
            'city' => 'Moreno Valley',
            'state_code' => 'CA',
            'zip_code' => '92555',
            'apply_url' => 'https://example.com/careers/'.fake()->uuid(),
        ];
    }

    public function remote(): static
    {
        return $this->state([
            'workplace' => 'remote',
            'city' => null,
            'state_code' => null,
            'zip_code' => null,
        ]);
    }

    public function published(): static
    {
        return $this->state(['status' => ListingStatus::Published]);
    }
}
