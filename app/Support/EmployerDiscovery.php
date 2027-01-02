<?php

namespace App\Support;

use App\Models\EmployerReputation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as Query;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

final readonly class EmployerDiscovery
{
    public const RATINGS = ['published' => 'Any published score', '3' => '3.0+', '4' => '4.0+', '4.5' => '4.5+'];

    public const MINIMUMS = [1, 5, 10, 20, 50];

    public const JOB_FIELDS = ['specialty' => 'Automotive specialty', 'brand' => 'Vehicle brand'];

    public array $filters;

    public function __construct(array $input)
    {
        $options = [
            'verified' => ['1'], 'rating' => array_keys(self::RATINGS), 'interview' => array_keys(self::RATINGS),
            'climate' => array_keys(WorkplaceProfile::CLIMATES), 'service_bays' => self::MINIMUMS, 'technicians' => self::MINIMUMS,
        ];
        $filters = [];
        foreach ($options as $key => $choices) {
            if (in_array($input[$key] ?? null, array_map('strval', $choices), true)) {
                $filters[$key] = $input[$key];
            }
        }
        foreach (self::JOB_FIELDS as $key => $label) {
            $term = $input[$key] ?? null;
            if (is_string($term) && filled($term)) {
                $filters[$key] = mb_substr(trim($term), 0, 80);
            }
        }
        $requested = array_filter(Arr::wrap($input['features'] ?? []), 'is_string');
        $features = array_intersect(array_keys(array_merge(...array_values(WorkplaceProfile::FEATURES))), $requested);
        if ($features) {
            $filters['features'] = array_values($features);
        }
        $this->filters = $filters;
    }

    public static function directoryUrl(Request $request, int $company): string
    {
        $filters = array_filter($request->only('q', 'location', 'radius', 'type', 'sort', 'page'), 'is_scalar');
        $filters += (new self($request->input()))->filters;

        return route('companies.index', $filters).'#company-'.$company;
    }

    public function filtersWorkplace(): bool
    {
        return (bool) Arr::only($this->filters, ['features', 'climate', ...array_keys(WorkplaceProfile::COUNTS)]);
    }

    public function filtersJobs(): bool
    {
        return (bool) Arr::only($this->filters, array_keys(self::JOB_FIELDS));
    }

    public function chips(): array
    {
        $chips = [];
        $options = array_merge(...array_values(WorkplaceProfile::FEATURES));
        foreach ($this->filters as $key => $value) {
            if ($key === 'features') {
                foreach ($value as $index => $feature) {
                    $chips["features.$index"] = $options[$feature];
                }

                continue;
            }

            $chips[$key] = match ($key) {
                'verified' => 'Business verified',
                'rating', 'interview' => ($key === 'rating' ? 'Overall' : 'Interview').' · '.self::RATINGS[$value],
                'climate' => WorkplaceProfile::CLIMATES[$value],
                'service_bays', 'technicians' => $value.'+ '.strtolower(WorkplaceProfile::COUNTS[$key]),
                default => self::JOB_FIELDS[$key].' · '.$value,
            };
        }

        return $chips;
    }

    // The public opening that matches the location and title must also match each job filter.
    public function applyToJobs(Builder $jobs): void
    {
        foreach (['specialty' => ['specialties', 'required_specialties', 'preferred_specialties'], 'brand' => ['vehicle_brands']] as $key => $fields) {
            if (! isset($this->filters[$key])) {
                continue;
            }
            $jobs->where(function (Builder $query) use ($key, $fields) {
                foreach ($fields as $field) {
                    $items = $query->getConnection()->getDriverName() === 'sqlite'
                        ? "json_each(job_listings.$field) AS items"
                        : "JSON_TABLE(job_listings.$field, '$[*]' COLUMNS (value VARCHAR(80) PATH '$')) AS items";
                    $query->orWhereRaw("(select 1 from $items where instr(lower(items.value), lower(?)) > 0 limit 1) = 1", [$this->filters[$key]]);
                }
            });
        }
    }

    public function applyToCompanies(Builder $companies, string $sort): void
    {
        if (isset($this->filters['verified'])) {
            $companies->whereHas('currentVerification');
        }
        $ratings = Arr::only($this->filters, ['rating', 'interview']);
        if ($ratings || $sort === 'rating') {
            $scores = EmployerReputation::publiclyRated()->select('employer_id');
            foreach (['rating' => 'overall', 'interview' => 'interview'] as $key => $category) {
                $scores->selectRaw("cast(json_extract(published, '$.categories.$category.average') as decimal(3,1)) as $key");
            }
            $companies->leftJoinSub($scores, 'scores', 'scores.employer_id', '=', 'employers.id');
            foreach ($ratings as $key => $minimum) {
                $companies->where("scores.$key", '>=', $minimum === 'published' ? 1 : $minimum);
            }
            if ($sort === 'rating') {
                $companies->orderByDesc('scores.rating');
            }
        }

        if (! $this->filtersWorkplace()) {
            return;
        }

        // Evaluate the entire set against one workplace. Never combine facilities across branches.
        $main = DB::query()->selectRaw('1');
        $sqlite = $companies->getConnection()->getDriverName() === 'sqlite';
        $position = $sqlite ? 'branch.key + 1' : 'branch.site_number';
        $branches = DB::query()->fromRaw($sqlite
            ? 'json_each(employers.career_locations) as branch'
            : "JSON_TABLE(employers.career_locations, '$[*]' COLUMNS (site_number FOR ORDINALITY, value JSON PATH '$')) as branch")
            ->selectRaw("json_object('name', json_extract(branch.value, '$.name'), 'position', $position)")
            ->limit(1);
        $this->matchWorkplace($main, 'employers.workplace_profile');
        $this->matchWorkplace($branches, 'branch.value->workplace');

        $companies->where(fn ($query) => $query->whereExists($main)->orWhereExists($branches))
            ->selectSub($branches, 'matching_branch')->withCasts(['matching_branch' => 'array']);
    }

    private function matchWorkplace(Query $query, string $profile): void
    {
        if (isset($this->filters['climate'])) {
            $query->where("{$profile}->climate", $this->filters['climate']);
        }
        foreach (WorkplaceProfile::COUNTS as $key => $label) {
            if (isset($this->filters[$key])) {
                $query->where("{$profile}->$key", '>=', (int) $this->filters[$key]);
            }
        }
        foreach ($this->filters['features'] ?? [] as $feature) {
            $query->whereJsonContains("{$profile}->features", $feature);
        }
    }
}
