<?php

namespace Database\Factories;

use App\Enums\EmployerStatus;
use App\Models\Employer;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Employer> */
class EmployerFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'name' => fake()->company().' Motors',
            'website' => 'https://example.com',
            'status' => EmployerStatus::Pending,
        ];
    }

    public function active(): static
    {
        return $this->state(['status' => EmployerStatus::Active]);
    }
}
