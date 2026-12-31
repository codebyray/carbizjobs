<?php

namespace App\Services;

use App\Models\ExternalJob;
use App\Models\JobListing;
use App\Models\User;
use App\Support\AutomotiveDetails;
use App\Support\AutomotiveFilters;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

final class AutomotiveMatch
{
    public const CHOICES = [
        'compensation' => 'Pay structure', 'schedule' => 'Work schedule',
        'weekends' => 'Weekends', 'benefits' => 'Benefits and incentives',
    ];

    public const DETAILS = [...AutomotiveDetails::QUALIFICATIONS, 'experience_years', 'guaranteed_hours'];

    public static function rules(): array
    {
        $rules = Arr::only(AutomotiveDetails::rules(), self::DETAILS);
        $options = AutomotiveFilters::options();
        foreach (self::CHOICES as $key => $label) {
            $rules[$key] = ['sometimes', 'array', 'list', 'max:'.count($options[$key])];
            $rules[$key.'.*'] = ['string', 'distinct', Rule::in(array_keys($options[$key]))];
        }

        return $rules;
    }

    public static function preferences(array $data): array
    {
        return array_filter(Arr::only($data, [...self::DETAILS, ...array_keys(self::CHOICES)]), filled(...));
    }

    public static function forCandidate(User $candidate): array
    {
        $preferences = self::preferences($candidate->recommendation_preferences ?? []);
        if ($candidate->can('profile.own.view')) {
            foreach ($candidate->certifications()->current()->where('use_for_matching', true)->get(['kind', 'name']) as $item) {
                $preferences[$item->field()][] = $item->name;
            }
        }

        return $preferences;
    }

    // Only project the viewer's own comparisons. Never put the private answers in a Livewire property.
    public static function onBoard(?User $viewer, Builder ...$queries): void
    {
        if (! $viewer?->hasVerifiedEmail() || ! $viewer->can(['candidate-portal', 'jobs.view'])) {
            return;
        }

        $preferences = self::forCandidate($viewer);
        if ($preferences) {
            foreach ($queries as $jobs) {
                if ($jobs->getQuery()->columns === null) {
                    $jobs->select($jobs->getModel()->getTable().'.*');
                }
                self::selectScores($jobs, $preferences);
                $jobs->afterQuery(function ($results) use ($preferences) {
                    foreach ($results as $job) {
                        $job->automotive_match = self::explain($job, $preferences);
                    }
                });
            }
        }
    }

    // Use the same comparisons for ranking the full pool and explaining visible board results.
    public static function selectScores(Builder $jobs, array $preferences): array
    {
        $columns = [];
        $add = function (string $field, string $sql, array $bindings = []) use ($jobs, &$columns) {
            $columns[] = 'fit_'.$field;
            $jobs->selectRaw("CASE $sql ELSE 0 END AS fit_$field", $bindings);
        };

        $direct = $jobs->getModel() instanceof JobListing;
        foreach (['compensation' => 'pay_basis', 'schedule' => 'work_schedule', 'weekends' => 'weekends'] as $key => $column) {
            if (($direct || $column === 'pay_basis') && ($choices = $preferences[$key] ?? [])) {
                $slots = implode(',', array_fill(0, count($choices), '?'));
                $add($key, "WHEN $column IN ($slots) THEN 2", $choices);
            }
        }
        if (! $direct) {
            return $columns;
        }

        if (isset($preferences['experience_years'])) {
            $add('experience_years', 'WHEN experience_years <= ? THEN 3 WHEN experience_years IS NOT NULL THEN -4', [$preferences['experience_years']]);
        }
        if (isset($preferences['guaranteed_hours'])) {
            $add('guaranteed_hours', 'WHEN guaranteed_hours >= ? THEN 2', [$preferences['guaranteed_hours']]);
        }
        foreach (array_intersect([...AutomotiveDetails::FLAGS, ...AutomotiveDetails::AMOUNTS], $preferences['benefits'] ?? []) as $field) {
            $add($field, "WHEN $field > 0 THEN 1");
        }

        foreach (AutomotiveDetails::LISTS as $field) {
            $key = str_replace('preferred_', '', $field);
            if (empty($preferences[$key])) {
                continue;
            }
            $values = array_map(fn ($item) => AutomotiveDetails::key($key, $item), $preferences[$key]);
            $slots = implode(',', array_fill(0, count($values), '?'));
            // Compare whole list entries. A1 must never match A10, even inside JSON.
            $sqlite = $jobs->getConnection()->getDriverName() === 'sqlite';
            $items = $sqlite ? "json_each(job_listings.$field) AS items"
                : "JSON_TABLE(job_listings.$field, '$[*]' COLUMNS (value VARCHAR(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin PATH '$')) AS items";
            $name = 'lower(items.value)';
            if (str_ends_with($field, 'ase_certifications')) {
                $name = "CASE WHEN substr($name, 1, 4) = 'ase ' THEN ltrim(substr($name, 5)) ELSE $name END";
            }
            if (in_array($field, ['ase_certifications', 'manufacturer_certifications'], true)) {
                $length = $sqlite ? 'json_array_length' : 'json_length';
                $add($field, "WHEN EXISTS (SELECT 1 FROM $items WHERE $name NOT IN ($slots)) THEN -5
                    WHEN $length($field) > 0 THEN 5", $values);
            } else {
                $add($field, "WHEN EXISTS (SELECT 1 FROM $items WHERE $name IN ($slots)) THEN 3", $values);
            }
        }

        return $columns;
    }

    public static function explain(JobListing|ExternalJob $job, array $preferences): ?array
    {
        $scores = [];
        foreach ($job->getAttributes() as $column => $score) {
            if (str_starts_with($column, 'fit_') && $score) {
                $scores[substr($column, 4)] = (int) $score;
            }
        }
        if (! $scores) {
            return null;
        }

        $matches = $review = [];
        $options = AutomotiveFilters::options();
        arsort($scores);
        foreach ($scores as $field => $points) {
            $label = match ($field) {
                'experience_years' => $job->experience_years === 0 ? 'No experience required'
                    : $job->experience_years.'+ '.str('year')->plural($job->experience_years).' of experience',
                'ase_certifications' => 'Required ASE certifications',
                'manufacturer_certifications' => 'Required manufacturer certifications',
                'preferred_ase_certifications' => 'Preferred ASE certification',
                'preferred_manufacturer_certifications' => 'Preferred manufacturer certification',
                'vehicle_brands' => 'Vehicle brand',
                'specialties' => 'Specialty',
                'guaranteed_hours' => $job->guaranteed_hours.' guaranteed hours',
                'compensation' => $options['compensation'][$job->pay_basis->value],
                'schedule' => $options['schedule'][$job->work_schedule],
                'weekends' => $options['weekends'][$job->weekends],
                default => $options['benefits'][$field],
            };
            if (in_array($field, AutomotiveDetails::LISTS, true)) {
                $key = str_replace('preferred_', '', $field);
                $answers = array_map(fn ($item) => AutomotiveDetails::key($key, $item), $preferences[$key] ?? []);
                $items = array_filter($job->$field, fn ($item) => in_array(AutomotiveDetails::key($key, $item), $answers, true) === ($points > 0));
                if ($items) {
                    $label .= ' ('.implode(', ', $items).')';
                }
            }
            if ($points < 0) {
                $review[] = $label;
            } else {
                $matches[] = $label;
            }
        }

        $count = count($matches);
        $title = $review ? 'Review requirements' : ($count === 1 ? '1 matching detail' : "$count matching details");

        return compact('title', 'matches', 'review');
    }
}
