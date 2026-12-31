<?php

namespace App\Support;

use App\Models\Department;
use Illuminate\Support\Str;

final class CareerPaths
{
    // Keep guides, cross-department moves and the sitemap on the same active taxonomy.
    public static function guides(): array
    {
        $paths = config('career-paths');
        $departments = Department::where('is_active', true)->whereIn('slug', array_keys($paths))
            ->with(['categories' => fn ($query) => $query->where('is_active', true)])
            ->get()->keyBy('slug');

        $guides = [];
        foreach ($paths as $slug => $path) {
            if (! isset($departments[$slug])) {
                continue;
            }

            $department = $departments[$slug];
            $categories = $department->categories->keyBy('slug');
            $roles = [];
            foreach ($path['roles'] as $key => $role) {
                $category = $categories->get($role['category'] ?? $key);
                if ($category) {
                    $roles[$key] = array_merge($role, ['category' => $category, 'department' => $slug]);
                }
            }
            if ($roles) {
                $guides[$slug] = ['name' => $department->name, 'roles' => $roles] + $path;
            }
        }

        return $guides;
    }

    public static function roles(array $guides): array
    {
        $roles = [];
        foreach ($guides as $guide) {
            $roles += $guide['roles'];
        }

        return $roles;
    }

    public static function forCategory(string $category): ?string
    {
        foreach (config('career-paths') as $slug => $path) {
            if (isset($path['roles'][$category])) {
                return route('careers.show', $slug).'#'.$category;
            }
        }

        return null;
    }

    public static function forBoard(?string $category, ?string $department, array $activeCategories): string
    {
        if ($category && ($url = self::forCategory($category))) {
            return $url;
        }
        if ($department && array_intersect_key(config('career-paths.'.$department.'.roles', []), $activeCategories)) {
            return route('careers.show', $department);
        }

        return route('careers.index');
    }

    public static function search(array $guides, string $query): array
    {
        // Match short codes like EV, IT and A5 as whole words.
        $terms = Str::slug($query, ' ');
        if ($terms === '') {
            return [];
        }
        $terms = array_map(fn ($term) => strlen($term) <= 3 ? ' '.$term.' ' : $term, explode(' ', $terms));
        foreach ($guides as $slug => $guide) {
            $matches = [];
            foreach ($guide['roles'] as $key => $role) {
                $text = implode(' ', [$guide['name'], $role['title'], $role['category']->name,
                    $role['stage'], $role['experience'], $role['training']]);
                if (Str::containsAll(' '.Str::slug($text, ' ').' ', $terms)) {
                    $matches[$key] = $role;
                }
            }
            if ($matches) {
                $guides[$slug]['roles'] = $matches;
            } else {
                unset($guides[$slug]);
            }
        }

        return $guides;
    }
}
