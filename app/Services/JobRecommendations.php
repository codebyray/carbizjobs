<?php

namespace App\Services;

use App\Models\CandidateProfile;
use App\Models\Employer;
use App\Models\ExternalJob;
use App\Models\JobListing;
use App\Models\User;
use App\Support\AutomotiveDetails;
use App\Support\EmployerDiscovery;
use App\Support\JobFacets;
use App\Support\JobLocation;
use App\Support\JobSearch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class JobRecommendations
{
    private array $preferences;

    private array $automotive;

    private array $categories = [];

    private array $zips = [];

    private bool $follows = false;

    private array $searches = [];

    private ?CandidateProfile $early = null;

    public readonly JobLocation $area;

    public readonly bool $personalized;

    public function __construct(private User $user, private JobFacets $facets)
    {
        $this->preferences = $user->recommendation_preferences ?? [];
        $this->automotive = AutomotiveMatch::forCandidate($user);
        if ($user->can('profile.own.view')) {
            $this->early = CandidateProfile::where('user_id', $user->id)->whereNotNull('career_stage')
                ->first(['opportunity_types', 'schedule_preferences']);
        }
        $this->area = new JobLocation($this->preferences['location'] ?? '', (string) ($this->preferences['radius'] ?? JobLocation::DEFAULT_MILES));

        if ($user->can('jobs.saved.view')) {
            $saved = $user->savedJobs()->with([
                'jobListing' => fn ($jobs) => $jobs->visible()->select('id', 'job_category_id', 'zip_code'),
                'externalJob' => fn ($jobs) => $jobs->visible()->select('id', 'job_category_id', 'zip_code'),
            ])->latest('id')->limit(30)->get()->map->listing()->filter();

            $this->categories = $saved->pluck('job_category_id')->filter()->unique()->values()->all();
            $this->zips = $saved->pluck('zip_code')->filter()->unique()->values()->all();
        }

        if ($user->can('job-alerts.own.view')) {
            $this->follows = $user->employerFollows()->exists();
            $alerts = $user->jobAlerts()->where('is_enabled', true)->latest('updated_at')->latest('id')->limit(3)->get(['filters']);
            $this->addSearches('Matches a job alert', $alerts->pluck('filters')->all());
        }
        if ($this->preferences['use_history'] ?? false) {
            $this->addSearches('Matches a recent search', $user->recommendation_searches ?? []);
        }

        $this->personalized = $this->early || $this->hasFilters() || $this->automotive || $this->follows || $this->categories || $this->zips || $this->searches;
    }

    public function earlyCareer(): bool
    {
        return $this->early !== null;
    }

    private function hasFilters(): bool
    {
        return $this->area->summary !== '' || ! empty($this->preferences['categories']) || ! empty($this->preferences['workplace']);
    }

    private function addSearches(string $reason, array $searches): void
    {
        foreach ($searches as $criteria) {
            if (! $criteria) {
                continue;
            }
            $filters = $this->facets->forSearch($criteria);
            // Retired filters must not turn an old search into a match for every job.
            foreach (JobSearch::FILTERS as $field) {
                if (isset($criteria[$field]) && ! $filters->selected[$field]) {
                    continue 2;
                }
            }
            $area = new JobLocation($criteria['location'] ?? '', $criteria['radius'] ?? JobLocation::DEFAULT_MILES);
            $this->searches[$reason][] = [$area, $filters, $criteria['q'] ?? ''];
        }
    }

    public function direct(int $limit = 12): Collection
    {
        return $this->rank(JobListing::visible(), $limit);
    }

    public function partners(int $limit = 8): Collection
    {
        return $this->rank(ExternalJob::visible(), $limit);
    }

    public function preview(): Collection
    {
        $jobs = $this->direct(3);

        return $jobs->count() === 3 ? $jobs : $jobs->concat($this->partners(3 - $jobs->count()));
    }

    public function employers(EmployerDiscovery $criteria): Collection
    {
        $openings = JobListing::publiclyAttributed();
        if ($criteria->filters) {
            $companies = Employer::query();
            $criteria->applyToCompanies($companies, 'name');
            // Resolve each company's workplace filters before joining its eligible openings.
            $openings->joinSub($companies->select('employers.id as eligible_company_id')->distinct(),
                'eligible_companies', 'eligible_companies.eligible_company_id', '=', 'job_listings.employer_id');
        }

        return $this->rank($openings, 12, $criteria);
    }

    private function rank(Builder $jobs, int $limit, ?EmployerDiscovery $employers = null): Collection
    {
        $model = $jobs->getModel();
        $direct = $model instanceof JobListing;
        $table = $model->getTable();
        $key = $direct ? 'job_listing_id' : 'external_job_id';
        // Keep long descriptions and outbound URLs out of the ranked result set.
        $jobs->select([
            "$table.id", 'title', 'city', 'state_code', 'workplace', 'eligible_states',
            'employment_type_id', 'published_at', 'pay_min_cents', 'pay_max_cents', 'pay_basis', 'pay_notes',
            ...($direct ? ['employer_id', 'is_confidential', ...($this->automotive ? AutomotiveDetails::FIELDS : ['program_type', 'experience_years'])] : ['company_name', 'job_source_id']),
        ]);
        foreach (['saved_jobs', 'job_applications', 'dismissed_jobs'] as $excluded) {
            $jobs->whereNotIn("$table.id", DB::table($excluded)->select($key)
                ->where('user_id', $this->user->id)->whereNotNull($key));
        }

        $this->area->apply($jobs);
        if ($categories = $this->preferences['categories'] ?? []) {
            $jobs->whereHas('category', fn ($q) => $q->whereIn('slug', $categories));
        }
        if ($workplace = $this->preferences['workplace'] ?? null) {
            $jobs->where('workplace', $workplace);
        }

        // Each signal scores once, even if several searches or bookmarks overlap.
        $reasons = [];
        $signal = function (string $label, int $weight, string $condition, array $bindings) use ($jobs, &$reasons) {
            $column = 'signal_'.count($reasons);
            $reasons[$column] = $label;
            $jobs->selectRaw("CASE WHEN $condition THEN $weight ELSE 0 END AS $column", $bindings);
        };

        if ($employers && $this->user->can('jobs.saved.view')) {
            $saved = $this->user->savedEmployers()->select('employer_id');
            $jobs->whereNotIn('employer_id', $saved);
            $types = Employer::publicCareers()->whereIn('id', $saved)->whereNotNull('business_type')->distinct()->pluck('business_type');
            if ($types->isNotEmpty()) {
                $similar = Employer::whereIn('business_type', $types)->select('id')->toBase();
                $signal('Same business type as a saved employer', 2, 'employer_id IN ('.$similar->toSql().')', $similar->getBindings());
            }
        }
        if ($direct && $this->early) {
            (new EarlyCareerMatch)->forCandidate($this->early, $signal);
        }
        if ($direct && $this->follows) {
            $follows = $this->user->employerFollows()->select('employer_id')->toBase();
            $signal('Employer you follow', 8, 'is_confidential = ? AND employer_id IN ('.$follows->toSql().')',
                [false, ...$follows->getBindings()]);
        }
        foreach ($this->searches as $reason => $searches) {
            $conditions = [];
            $bindings = [];
            foreach ($searches as [$area, $filters, $keywords]) {
                $ids = JobSearch::filter($model->newQuery(), $area, $filters, $keywords, counts: false)
                    ->reorder()->select("$table.id")->toBase();
                $conditions[] = "$table.id IN (".$ids->toSql().')';
                array_push($bindings, ...$ids->getBindings());
            }
            $signal($reason, 4, implode(' OR ', $conditions), $bindings);
        }
        if ($this->categories) {
            $parameters = implode(',', array_fill(0, count($this->categories), '?'));
            $signal('Same category as a saved job', 3, "job_category_id IN ($parameters)", $this->categories);
        }
        if ($this->zips) {
            $parameters = implode(',', array_fill(0, count($this->zips), '?'));
            $signal('Same ZIP as a saved job', 2, "zip_code IN ($parameters)", $this->zips);
        }

        $scores = [...AutomotiveMatch::selectScores($jobs, $this->automotive), ...array_keys($reasons)];
        $filtered = $this->hasFilters() || $employers?->filters;
        if ($scores) {
            // Rank the full eligible set before limiting results. The inner query applies visibility and soft deletes.
            $score = implode(' + ', $scores);
            $jobs = $model->newQueryWithoutScopes()->fromSub($jobs->toBase(), $table)->select("$table.*")
                ->selectRaw("($score) as relevance")->orderByDesc('relevance');
            if (! $filtered) {
                // Keep a genuine match visible even when a requirement needs review.
                $jobs->whereAny($scores, '>', 0);
            }
        } elseif ($this->personalized && ! $filtered) {
            // Employer follows alone cannot match third-party company names.
            return collect();
        }

        if ($employers) {
            // Pick the best eligible opening per company before limiting the feed.
            $order = ($scores ? 'relevance desc, ' : '').'published_at desc, id desc';
            $best = DB::query()->fromSub($jobs->reorder()->toBase(), 'ranked')->select('ranked.*')
                ->selectRaw("row_number() over (partition by employer_id order by $order) as company_rank");
            $jobs = $model->newQueryWithoutScopes()->fromSub($best, $table)->where('company_rank', 1)->orderByRaw($order);
            $jobs->with(['employer' => function ($query) use ($employers) {
                $query->publicCareers()->select('employers.id', 'employers.user_id', 'name', 'profile_slug', 'logo_path', 'business_type')
                    ->withBusinessBadge()->withCount('publicOpenings');
                $employers->applyToCompanies($query->getQuery(), 'name');
            }]);
        } else {
            $jobs->with($direct ? 'employer' : 'source')->latest('published_at')->latest('id');
        }
        $results = $jobs->limit($limit)->get();
        if ($employers) {
            $results = $results->filter(fn ($job) => $job->employer !== null)->values();
        }
        $this->facets->attachEmploymentTypes($results);
        foreach ($results as $job) {
            $labels = [];
            foreach ($reasons as $column => $reason) {
                if ($job->$column) {
                    $labels[] = $reason;
                }
            }
            $job->automotive_match = AutomotiveMatch::explain($job, $this->automotive);
            if ($employers) {
                if ($this->area->summary) {
                    $labels[] = 'Jobs '.$this->area->summary;
                }
                if (! empty($this->preferences['categories'])) {
                    $labels[] = 'Preferred job category';
                }
                if ($workplace) {
                    $labels[] = $this->facets->options['workplace'][$workplace];
                }
                if ($employers->filters) {
                    $labels[] = 'Matches your employer preferences';
                }
            }
            if (! $labels && ! $job->automotive_match) {
                $labels[] = match (true) {
                    ! $this->personalized => 'Latest opening',
                    (bool) $this->automotive => 'Matches your job filters',
                    default => 'Matches your preferences',
                };
            }
            $job->match_reasons = $labels;
        }

        return $results;
    }
}
