<?php

namespace App\Support;

use App\Models\EmploymentType;
use App\Models\JobListing;
use Illuminate\Database\Eloquent\Builder;

final class JobFacets
{
    public const MULTI = ['department', 'type', 'workplace', 'states', ...AutomotiveFilters::MULTI];

    public const PAY = [
        'listed' => 'Pay disclosed',
        'hourly-20' => '$20+ per hour',
        'hourly-30' => '$30+ per hour',
        'hourly-40' => '$40+ per hour',
        'annual-50000' => '$50,000+ per year',
        'annual-75000' => '$75,000+ per year',
        'annual-100000' => '$100,000+ per year',
        'annual-125000' => '$125,000+ per year',
    ];

    public ?CampusJobs $campus = null;

    public array $options;

    public array $selected = [];

    public array $counts = [];

    private array $departmentByCategory = [];

    private array $categoryDepartments = [];

    private array $typeById;

    private array $types;

    private array $totals = [];

    public function __construct(array $values)
    {
        $data = JobReferenceData::filters();
        $this->departmentByCategory = $data['departmentByCategory'];
        $this->categoryDepartments = $data['categoryDepartments'];
        $types = EmploymentType::hydrate($data['types']);
        $this->types = $types->keyBy('id')->all();
        $types = $types->where('is_active', true);
        $this->typeById = $types->pluck('slug', 'id')->all();
        $this->options = [
            'department' => $data['departments'],
            'type' => $types->pluck('name', 'slug')->all(),
            'workplace' => ['onsite' => 'On-site', 'hybrid' => 'Hybrid', 'remote' => 'Remote'],
            'states' => $data['states'],
            'category' => $data['categories'],
            'pay' => self::PAY,
            ...AutomotiveFilters::options(),
            'posted' => [1 => 'Last 24 hours', 7 => 'Last 7 days', 30 => 'Last 30 days'],
        ];

        $this->selectFilters($values);
    }

    public function departmentFor(string $category): ?string
    {
        return $this->categoryDepartments[$category] ?? null;
    }

    public function forSearch(array $values): self
    {
        $selection = clone $this;
        $selection->totals = [];
        $selection->selectFilters($values);

        return $selection;
    }

    private function selectFilters(array $values): void
    {
        $key = is_string($values['campus'] ?? null) ? $values['campus'] : '';
        if ($key !== '' && ! preg_match('/^(school|program)-[1-9][0-9]{0,17}$/D', $key)) {
            $values['campus'] = $key = 'unavailable';
        }
        $this->campus = $key !== '' ? CampusJobs::resolve($key) : null;
        $this->options['campus'] = $key === '' ? [] : [$key => $this->campus?->label() ?? 'School or program unavailable'];
        foreach ($this->options as $field => $options) {
            $keys = in_array($field, self::MULTI, true) ? explode(',', $values[$field] ?? '') : [$values[$field] ?? ''];
            $this->selected[$field] = array_intersect_key($options, array_flip($keys));
            $this->counts[$field] = array_fill_keys(array_keys($options), 0);
        }
    }

    public function advanced(): array
    {
        return array_intersect_key($this->selected, array_flip(AutomotiveFilters::FIELDS));
    }

    public function apply(Builder $jobs, bool $counts = true): void
    {
        $filters = $this->selected;
        if ($filters['posted']) {
            $jobs->where('published_at', '>=', now()->subDays((int) array_key_first($filters['posted'])));
        }
        if ($filters['category']) {
            $jobs->whereHas('category', fn ($q) => $q->whereSlug(array_key_first($filters['category'])));
        }
        if ($pay = array_key_first($filters['pay'])) {
            if ($pay === 'listed') {
                $jobs->where(fn ($q) => $q->whereNotNull('pay_min_cents')->orWhereNotNull('pay_max_cents'));
            } else {
                [$basis, $minimum] = explode('-', $pay);
                $jobs->where('pay_basis', $basis)->where('pay_min_cents', '>=', (int) $minimum * 100);
            }
        }

        AutomotiveFilters::apply($jobs, $this->advanced());
        if ($filters['campus'] && $jobs->getModel() instanceof JobListing) {
            if ($this->campus) {
                $this->campus->apply($jobs);
            } else {
                $jobs->whereRaw('1 = 0');
            }
        }

        // Count each source once before narrowing groups with alternative counts.
        if ($counts) {
            $this->countOptions(clone $jobs);
        }

        if ($filters['department']) {
            $jobs->whereIn('job_category_id', array_keys(array_intersect($this->departmentByCategory, array_keys($filters['department']))));
        }
        if ($filters['type']) {
            $jobs->whereIn('employment_type_id', array_keys(array_intersect($this->typeById, array_keys($filters['type']))));
        }
        if ($filters['workplace']) {
            $jobs->whereIn('workplace', array_keys($filters['workplace']));
        }
        if ($filters['states']) {
            JobLocation::inStates($jobs, array_keys($filters['states']));
        }
    }

    public function attachEmploymentTypes(iterable $jobs): void
    {
        foreach ($jobs as $job) {
            $job->setRelation('employmentType', $this->types[$job->employment_type_id]);
        }
    }

    public function totalFor(string $model): int
    {
        return $this->totals[$model];
    }

    private function countOptions(Builder $jobs): void
    {
        $model = $jobs->getModel()::class;
        $this->totals[$model] = 0;
        $columns = ['job_category_id', 'employment_type_id', 'workplace', 'state_code', 'eligible_states'];
        $groups = $jobs->toBase()->select($columns)->selectRaw('count(*) as total')->groupBy($columns)->cursor();

        foreach ($groups as $row) {
            $keys = [
                'department' => [$this->departmentByCategory[$row->job_category_id] ?? null],
                'type' => [$this->typeById[$row->employment_type_id] ?? null],
                'workplace' => [$row->workplace],
                'states' => $row->workplace === 'remote'
                    ? ($row->eligible_states === null ? array_keys($this->options['states']) : json_decode($row->eligible_states, true))
                    : [$row->state_code],
            ];

            // A count respects every other filter, leaving alternatives in its own group available.
            $misses = [];
            foreach ($keys as $field => $values) {
                if ($this->selected[$field] && ! array_intersect(array_keys($this->selected[$field]), $values)) {
                    $misses[] = $field;
                }
            }
            // Each group represents distinct listings, even for a remote role eligible in several states.
            if (! $misses) {
                $this->totals[$model] += (int) $row->total;
            }
            foreach ($keys as $field => $values) {
                if (! $misses || $misses === [$field]) {
                    foreach ($values as $value) {
                        if (isset($this->counts[$field][$value])) {
                            $this->counts[$field][$value] += $row->total;
                        }
                    }
                }
            }
        }
    }
}
