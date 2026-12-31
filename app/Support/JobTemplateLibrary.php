<?php

namespace App\Support;

use App\Models\Department;
use App\Models\EmploymentType;
use App\Models\JobCategory;
use App\Models\JobTemplate;
use App\Models\User;
use Illuminate\Support\Collection;

class JobTemplateLibrary
{
    public static function formOptions(): array
    {
        return [
            'departments' => Department::where('is_active', true)->orderBy('sort_order')
                ->with(['categories' => fn ($q) => $q->where('is_active', true)->orderBy('sort_order')])->get(),
            'types' => EmploymentType::where('is_active', true)->orderBy('sort_order')->get(),
        ];
    }

    public static function starters(): Collection
    {
        $type = EmploymentType::where('is_active', true)->where('slug', 'full-time')->value('id');
        if (! $type) {
            return collect();
        }

        $roles = collect(config('job-templates'));
        $categories = JobCategory::where('is_active', true)->whereIn('slug', $roles->keys())
            ->whereHas('department', fn ($q) => $q->where('is_active', true))->pluck('id', 'slug');

        return $roles->only($categories->keys())->map(fn ($role, $slug) => new JobTemplate([
            'name' => $role['title'],
            'title' => $role['title'],
            'job_category_id' => $categories[$slug],
            'employment_type_id' => $type,
            'summary' => $role['summary'],
            'description' => "Responsibilities\n• ".implode("\n• ", $role['responsibilities'])
                ."\n\nQualifications\n• ".implode("\n• ", $role['qualifications']),
        ]));
    }

    public static function resolve(User $user, mixed $key): ?JobTemplate
    {
        if ($key === null) {
            return null;
        }

        abort_unless(is_string($key), 404);
        if (ctype_digit($key)) {
            return $user->jobTemplates()->findOrFail($key);
        }

        return self::starters()->get($key) ?? abort(404);
    }
}
