<?php

namespace App\Support;

use App\Models\JobListing;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class JobSearch
{
    public const FILTERS = ['department', 'category', 'type', 'states', 'workplace', 'posted', 'pay', ...AutomotiveFilters::FIELDS];

    public static function boardRoute(array $filters): string
    {
        $category = $filters['category'] ?? null;
        if (is_string($category) && $category !== '' && isset(JobReferenceData::filters()['categories'][$category])) {
            return 'jobs.category';
        }

        $slug = $filters['department'] ?? '';

        return is_string($slug) && preg_match('/^[a-z0-9-]+$/D', $slug) ? 'jobs.department' : 'jobs.index';
    }

    public static function url(array $filters): string
    {
        return route(self::boardRoute($filters), $filters);
    }

    public static function criteria(array $input): array
    {
        $campus = $input['campus'] ?? '';
        if (! is_string($campus)) {
            throw ValidationException::withMessages(['campus' => 'Choose a school or program.']);
        }
        $facets = new JobFacets(compact('campus'));
        if ($campus !== '' && ! $facets->campus) {
            throw ValidationException::withMessages(['campus' => 'This school or program is no longer available.']);
        }
        $basic = Validator::make($input, [
            'q' => ['nullable', 'string', 'max:100'],
            'location' => ['nullable', 'string', 'max:100'],
            'radius' => ['nullable', Rule::in(JobLocation::JOB_DISTANCES)],
        ])->validate();
        $result = ['q' => trim($basic['q'] ?? ''), 'location' => trim($basic['location'] ?? '')];
        if ($result['location'] !== '') {
            $result['radius'] = (string) ($basic['radius'] ?? JobLocation::DEFAULT_MILES);
        }
        foreach (self::FILTERS as $field) {
            $value = $input[$field] ?? '';
            if ($value === '') {
                continue;
            }
            $values = is_array($value) ? $value : explode(',', (string) $value);
            if (! array_is_list($values) || (! in_array($field, JobFacets::MULTI, true) && count($values) !== 1)) {
                throw ValidationException::withMessages([$field => 'Choose a valid search filter.']);
            }
            foreach ($values as $key) {
                if (! is_string($key) || ! isset($facets->options[$field][$key])) {
                    throw ValidationException::withMessages([$field => 'This search filter is unavailable. Please choose another.']);
                }
            }
            $result[$field] = implode(',', array_keys(array_intersect_key($facets->options[$field], array_flip($values))));
        }

        return array_filter($result, fn ($item) => $item !== '');
    }

    public static function describe(array $filters, JobFacets $facets): string
    {
        $labels = [];
        if (isset($filters['campus']) && ! isset($facets->options['campus'][$filters['campus']])) {
            $facets = $facets->forSearch($filters);
        }
        if (isset($filters['q'])) {
            $labels[] = $filters['q'];
        }
        if (isset($filters['location'])) {
            $labels[] = $filters['location'];
            if (isset($filters['radius'])) {
                $labels[] = match ((string) $filters['radius']) {
                    JobLocation::ANY => 'Any distance',
                    '0' => 'Exact',
                    default => $filters['radius'].' mi',
                };
            }
        }
        foreach (self::FILTERS as $key) {
            if (isset($filters[$key])) {
                $labels[] = implode(', ', array_map(fn ($value) => $facets->options[$key][$value] ?? $value, explode(',', $filters[$key])));
            }
        }

        return $labels ? implode(' · ', $labels) : 'All US automotive jobs';
    }

    public static function filter(Builder $jobs, JobLocation $location, JobFacets $facets, string $keywords, string $sort = 'newest', bool $counts = true): Builder
    {
        $location->apply($jobs);

        $terms = preg_split('/\s+/u', trim(mb_substr($keywords, 0, 100)), 8, PREG_SPLIT_NO_EMPTY);
        foreach (array_unique($terms) as $term) {
            $like = '%'.strtr($term, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $jobs->where(function (Builder $query) use ($like, $term) {
                $query->whereRaw("title LIKE ? ESCAPE '!'", [$like])
                    ->orWhereRaw("summary LIKE ? ESCAPE '!'", [$like])
                    ->orWhereRaw("description LIKE ? ESCAPE '!'", [$like])
                    ->orWhereRaw("city LIKE ? ESCAPE '!'", [$like])
                    ->orWhere('state_code', strtoupper($term))
                    ->orWhereHas('category', fn ($q) => $q->whereRaw("name LIKE ? ESCAPE '!'", [$like]));
                if ($query->getModel() instanceof JobListing) {
                    // Search the public details too, even when a credential or brand only appears in a list.
                    foreach (AutomotiveDetails::JOB_LISTS as $column) {
                        $query->orWhereRaw("lower($column) LIKE lower(?) ESCAPE '!'", [$like]);
                    }
                    $program = match (strtolower($term)) {
                        'apprentice', 'apprentices', 'apprenticeship', 'apprenticeships' => 'apprenticeship',
                        'trainee', 'trainees' => 'trainee',
                        default => null,
                    };
                    if ($program) {
                        $query->orWhere('program_type', $program);
                    }
                    if (strtolower($term) === 'ase') {
                        $query->orWhereJsonLength('ase_certifications', '>', 0)
                            ->orWhereJsonLength('preferred_ase_certifications', '>', 0);
                    }
                    $query->orWhere(fn ($q) => $q->where('is_confidential', false)
                        ->whereHas('employer', fn ($q) => $q->whereRaw("name LIKE ? ESCAPE '!'", [$like])));
                } else {
                    $query->orWhereRaw("company_name LIKE ? ESCAPE '!'", [$like]);
                }
            });
        }

        $facets->apply($jobs, $counts);
        $jobs->select($jobs->getModel()->getTable().'.*');
        if ($location->hasDistance()) {
            $location->includeDistance($jobs);
            if ($sort === 'nearest') {
                $jobs->orderByRaw('nearby.distance_miles IS NULL')->orderBy('nearby.distance_miles');
            }
        }

        return $jobs->orderBy('published_at', $sort === 'oldest' ? 'asc' : 'desc')->orderByDesc('id');
    }
}
