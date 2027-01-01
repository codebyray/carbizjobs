<?php

namespace App\Support;

use App\Models\JobListing;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

final class TrainingDirectory
{
    public const TYPES = [
        'school' => 'Trade schools',
        'certification' => 'Courses & certifications',
        'apprenticeship' => 'Apprenticeships',
        'trainee' => 'Trainee roles',
        'sponsored' => 'Employer-sponsored',
    ];

    public function __construct(
        private JobLocation $area,
        private JobFacets $facets,
        private string $query,
        private string $type,
    ) {}

    public function programs(): Collection
    {
        $programs = collect(config('training'));
        $distances = $this->area->distancesFor($programs->pluck('campus.2')->filter()->all());
        $specialties = $this->facets->options['category'];
        $selected = array_key_first($this->facets->selected['category']);
        $terms = explode(' ', Str::slug($this->query, ' '));

        return $programs->filter(function ($program) use ($selected, $specialties, $distances, $terms) {
            if ($this->type && ! in_array($this->type, $program['types'], true)) {
                return false;
            }
            $matches = array_intersect_key($specialties, array_flip($program['specialties']));
            if (! $matches || ($selected && ! isset($matches[$selected]))) {
                return false;
            }
            if ($this->area->summary !== '') {
                if (! isset($program['campus'])) {
                    return false;
                }
                [$city, $state, $zip] = $program['campus'];
                if (! $this->area->matchesCampus($city, $state, $zip, $distances)) {
                    return false;
                }
            }
            if ($this->query === '') {
                return true;
            }

            $text = implode(' ', [$program['provider'], $program['title'], $program['summary'],
                $program['format'] ?? '', ...$matches, ...array_intersect_key(self::TYPES, array_flip($program['types']))]);
            $text = ' '.Str::slug($text, ' ').' ';
            foreach ($terms as $term) {
                if ($term === '' || ! str_contains($text, strlen($term) <= 3 ? ' '.$term.' ' : $term)) {
                    return false;
                }
            }

            return true;
        });
    }

    public function openings(int $page, int $perPage = 3): ?LengthAwarePaginator
    {
        if (! in_array($this->type, ['', ...array_keys(AutomotiveDetails::PROGRAMS), 'sponsored'], true)) {
            return null;
        }

        $jobs = JobListing::visible()->forHiring()->with('employer:id,name')
            ->whereHas('category', fn ($category) => $category->where('is_active', true)
                ->whereHas('department', fn ($department) => $department->where('is_active', true)))
            ->where(function (Builder $eligible) {
                if (isset(AutomotiveDetails::PROGRAMS[$this->type])) {
                    $eligible->where('program_type', $this->type);

                    return;
                }

                $eligible->where('paid_training', true)->orWhere('certification_reimbursement', true);
                if ($this->type === '') {
                    $eligible->orWhereIn('program_type', array_keys(AutomotiveDetails::PROGRAMS));
                }
            });

        // The employer may have selected a benefit without repeating it in the description.
        $keywords = $this->query;
        foreach (['paid_training', 'certification_reimbursement'] as $field) {
            $phrase = str_replace('_', ' ', $field);
            if (Str::lower($keywords) === $phrase) {
                $jobs->where($field, true);
                $keywords = '';
            }
        }

        return JobSearch::filter($jobs, $this->area, $this->facets, $keywords, counts: false)
            ->paginate($perPage, page: $page)->fragment('training-jobs');
    }
}
