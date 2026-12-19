<?php

namespace Database\Factories;

use App\Models\JobSource;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<JobSource> */
class JobSourceFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->company().' Careers',
            'slug' => fake()->unique()->slug(),
            'website' => 'https://example.com',
            'is_enabled' => false,
        ];
    }
}
