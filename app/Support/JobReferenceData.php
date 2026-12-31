<?php

namespace App\Support;

use App\Models\Department;
use App\Models\EmploymentType;
use App\Models\ExternalJob;
use App\Models\JobListing;
use App\Models\State;
use App\Models\ZipCode;
use Illuminate\Support\Facades\Cache;

final class JobReferenceData
{
    private const FILTERS = 'jobs:filters:v1';

    private const NAVIGATION_COUNTS = 'jobs:navigation-counts:v1';

    private const ALIASES = 'jobs:zip-aliases:v1';

    // Keep the key space fixed. No search terms, counts, models or viewer state.
    public static function filters(): array
    {
        return Cache::remember(self::FILTERS, 900, function () {
            $departments = Department::where('is_active', true)->orderBy('sort_order')
                ->with(['categories' => fn ($q) => $q->orderBy('sort_order')])->get();
            $categories = $departmentByCategory = $categoryDepartments = [];
            foreach ($departments as $department) {
                foreach ($department->categories as $category) {
                    $departmentByCategory[$category->id] = $department->slug;
                    if ($category->is_active) {
                        $categories[$category->slug] = $category->name;
                        $categoryDepartments[$category->slug] = $department->name;
                    }
                }
            }
            asort($categories);

            return compact('categories', 'departmentByCategory', 'categoryDepartments') + [
                'departments' => $departments->pluck('name', 'slug')->all(),
                'types' => EmploymentType::orderBy('sort_order')->toBase()->get()->map(fn ($type) => (array) $type)->all(),
                'states' => State::orderBy('name')->pluck('name', 'code')->all(),
            ];
        });
    }

    /** @return array{departments: array<string, int>, total: int} */
    public static function navigationCounts(): array
    {
        // Cache only public inventory. The board's visible scopes already exclude duplicates.
        return Cache::remember(self::NAVIGATION_COUNTS, 60, function () {
            $categories = self::filters()['departmentByCategory'];
            $direct = JobListing::visible()->toBase()->selectRaw('job_category_id, count(*) as openings')->groupBy('job_category_id');
            $partners = ExternalJob::visible()->toBase()->selectRaw('job_category_id, count(*) as openings')->groupBy('job_category_id');
            $departments = [];
            $total = 0;

            foreach ($direct->unionAll($partners)->get() as $group) {
                $total += $group->openings;
                if ($slug = $categories[$group->job_category_id] ?? null) {
                    $departments[$slug] = ($departments[$slug] ?? 0) + $group->openings;
                }
            }

            return compact('departments', 'total');
        });
    }

    public static function aliases(): array
    {
        return Cache::remember(self::ALIASES, 3600, function () {
            $index = [];
            foreach (ZipCode::whereJsonLength('aliases', '>', 0)->select('code', 'aliases')->cursor() as $zip) {
                foreach ($zip->aliases as $alias) {
                    $index[mb_strtolower($alias)][] = $zip->code;
                }
            }

            return $index;
        });
    }

    public static function forgetFilters(): void
    {
        Cache::forget(self::FILTERS);
        Cache::forget(self::NAVIGATION_COUNTS);
    }

    public static function forgetAliases(): void
    {
        Cache::forget(self::ALIASES);
    }
}
