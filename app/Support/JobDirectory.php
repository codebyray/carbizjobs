<?php

namespace App\Support;

use App\Enums\Workplace;
use App\Models\JobListing;
use Illuminate\Support\Str;

final class JobDirectory
{
    /** Only link to collections containing this opening. */
    public static function links(JobListing $job, bool $regional = true): array
    {
        $links = [];
        $category = $job->category;
        $active = $category->is_active && $category->department->is_active;
        if ($active) {
            $links[route('jobs.department', $category->department->slug)] = $category->department->name.' jobs';
            $links[route('jobs.category', $category->slug)] = $category->name.' jobs';
        }

        if ($regional && $job->workplace !== Workplace::Remote && $job->state) {
            $state = Str::slug($job->state->name);
            $links[route('jobs.place', $state)] = 'Jobs in '.$job->state->name;
            if ($city = Str::slug($job->city ?? '')) {
                $links[route('jobs.place', [$state, $city])] = 'Jobs in '.$job->city.', '.$job->state_code;
            }
            if ($active) {
                $links[route('jobs.category.place', [$category->slug, $state])] = $category->name.' jobs in '.$job->state->name;
                $department = $category->department;
                $links[route('jobs.department.place', [$department->slug, $state])] = $department->name.' jobs in '.$job->state->name;
                if ($city) {
                    $links[route('jobs.category.place', [$category->slug, $state, $city])] = $category->name.' jobs in '.$job->city.', '.$job->state_code;
                    $links[route('jobs.department.place', [$department->slug, $state, $city])] = $department->name.' jobs in '.$job->city.', '.$job->state_code;
                }
            }
        }

        return $links;
    }
}
