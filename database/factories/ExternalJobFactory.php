<?php

namespace Database\Factories;

use App\Models\EmploymentType;
use App\Models\ExternalJob;
use App\Models\JobCategory;
use App\Models\JobSource;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ExternalJob> */
class ExternalJobFactory extends Factory
{
    public function definition(): array
    {
        return [
            'job_source_id' => JobSource::factory(),
            'external_id' => fake()->uuid(),
            'company_name' => fake()->company(),
            'source_url' => 'https://example.com/jobs/'.fake()->uuid(),
            'last_seen_at' => now(),
            'published_at' => now(),
            'expires_at' => now()->addWeek(),
            'job_category_id' => fn () => JobCategory::where('slug', 'automotive-technician')->sole()->id,
            'employment_type_id' => fn () => EmploymentType::where('slug', 'full-time')->sole()->id,
            'title' => 'Automotive Technician',
            'city' => 'Moreno Valley',
            'state_code' => 'CA',
            'zip_code' => '92555',
            'apply_url' => 'https://example.com/careers/'.fake()->uuid(),
        ];
    }
}
