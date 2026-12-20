<?php

namespace App\Livewire;

use App\Enums\PromotionType;
use App\Models\ExternalJob;
use App\Models\JobListing;
use App\Models\JobPromotion;
use App\Models\JobSource;
use App\Services\Feeds\LiveJobSearch;
use App\Support\JobFacets;
use App\Support\JobLocation;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Renderless;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class JobBoard extends Component
{
    use WithPagination;

    #[Locked]
    public bool $allJobs = false;

    #[Url(as: 'q')]
    public string $keywords = '';

    #[Url]
    public string $location = '';

    #[Url]
    public string $radius = JobLocation::DEFAULT_MILES;

    #[Url]
    public string $department = '';

    #[Url]
    public string $category = '';

    #[Url]
    public string $type = '';

    #[Url]
    public string $states = '';

    #[Url]
    public string $pay = '';

    #[Url]
    public string $workplace = '';

    #[Url]
    public string $posted = '';

    #[Url]
    public string $sort = 'newest';

    private const FILTERS = ['department', 'category', 'type', 'states', 'workplace', 'posted', 'pay'];

    public function updated(string $name): void
    {
        if (! str_starts_with($name, 'paginators.')) {
            $this->resetListingPages();
        }
    }

    private function resetListingPages(): void
    {
        $this->resetPage('directPage');
        $this->resetPage('partnerPage');
    }

    #[Renderless]
    public function suggestLocations(string $term): array
    {
        return JobLocation::suggestions($term);
    }

    #[Renderless]
    public function searchPartner(string $slug, LiveJobSearch $search): array
    {
        $source = JobSource::liveProviders()->firstWhere('slug', $slug);
        abort_unless($source, 404);
        $rate = 'provider-search:'.$slug.':'.request()->ip();
        if (RateLimiter::tooManyAttempts($rate, 10)) {
            return ['error' => 'Please wait a minute before searching again.'];
        }
        RateLimiter::hit($rate, 60);
        try {
            $radius = in_array((int) $this->radius, JobLocation::DISTANCES, true) ? (string) (int) $this->radius : JobLocation::DEFAULT_MILES;

            return ['jobs' => $search->search($source, mb_substr($this->keywords, 0, 100), mb_substr($this->location, 0, 100), $radius)];
        } catch (\Throwable) {
            return ['error' => 'The partner search is unavailable. Please try again later.'];
        }
    }

    public function search(): void
    {
        $this->keywords = trim(mb_substr($this->keywords, 0, 100));
        $this->location = trim(mb_substr($this->location, 0, 100));
        $this->resetListingPages();
    }

    public function removeFilter(string $field, string $value = ''): void
    {
        if (in_array($field, self::FILTERS, true)) {
            $this->$field = implode(',', array_diff(explode(',', $this->$field), [$value]));
        } elseif (in_array($field, ['keywords', 'location'], true)) {
            $this->reset($field);
        }
        $this->resetListingPages();
    }

    public function clearFilters(): void
    {
        $this->reset('keywords', 'location', 'radius', 'sort', ...self::FILTERS);
        $this->resetListingPages();
    }

    private function filter(Builder $jobs, JobLocation $location, JobFacets $facets): Builder
    {
        $location->apply($jobs);

        $terms = preg_split('/\s+/u', trim(mb_substr($this->keywords, 0, 100)), 8, PREG_SPLIT_NO_EMPTY);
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
                    $query->orWhere(fn ($q) => $q->where('is_confidential', false)
                        ->whereHas('employer', fn ($q) => $q->whereRaw("name LIKE ? ESCAPE '!'", [$like])));
                } else {
                    $query->orWhereRaw("company_name LIKE ? ESCAPE '!'", [$like]);
                }
            });
        }

        $facets->apply($jobs);
        $jobs->select($jobs->getModel()->getTable().'.*');
        if ($location->hasDistance()) {
            $jobs->addSelect('nearby.distance_miles');
            if ($this->sort === 'nearest') {
                $jobs->orderByRaw('nearby.distance_miles IS NULL')->orderBy('nearby.distance_miles');
            }
        }

        return $jobs->orderBy('published_at', $this->sort === 'oldest' ? 'asc' : 'desc')->orderByDesc('id');
    }

    public function render(): View
    {
        $location = new JobLocation($this->location, $this->radius);
        if ($this->sort === 'nearest' && ! $location->hasDistance()) {
            $this->reset('sort');
        }
        $facets = new JobFacets($this->only(self::FILTERS));
        $direct = $this->filter(JobListing::visible()->with(['employer', 'employmentType']), $location, $facets);
        $partners = $this->filter(ExternalJob::visible()->with(['source', 'employmentType']), $location, $facets);
        $featured = fn (Builder $q) => $q->active(PromotionType::Featured);

        $rail = (clone $direct)->whereHas('promotions', $featured);
        $direct->whereDoesntHave('promotions', $featured);
        if ($this->sort === 'newest') {
            $bumps = JobPromotion::active(PromotionType::Bump)
                ->join('job_orders', 'job_orders.id', '=', 'job_promotions.job_order_id')
                ->selectRaw('job_orders.job_listing_id, max(job_promotions.starts_at) as bumped_at')
                ->groupBy('job_orders.job_listing_id');
            $direct->leftJoinSub($bumps, 'bumps', 'bumps.job_listing_id', '=', 'job_listings.id')
                ->addSelect('bumps.bumped_at')
                ->reorder()->orderByRaw('coalesce(bumps.bumped_at, job_listings.published_at) desc')
                ->orderByDesc('bumps.bumped_at')->orderByDesc('job_listings.id');
        }

        $query = $this->only(self::FILTERS) + [
            'q' => $this->keywords,
            'location' => $this->location,
            'radius' => $this->radius !== JobLocation::DEFAULT_MILES ? $this->radius : '',
            'sort' => $this->sort !== 'newest' ? $this->sort : '',
        ];

        return view('livewire.job-board', [
            'liveProviders' => JobSource::liveProviders(),
            'boardQuery' => array_filter($query, fn ($value) => $value !== ''),
            'area' => $location,
            'distances' => JobLocation::DISTANCES,
            'facets' => $facets,
            'featured' => $rail->get(),
            'direct' => $direct
                ->withExists(['promotions as highlighted' => fn (Builder $q) => $q->active(PromotionType::Highlighted)])
                ->paginate(10, pageName: 'directPage'),
            'partners' => $partners->paginate(10, pageName: 'partnerPage'),
            'filtered' => $this->keywords !== '' || $this->location !== '' || array_filter($facets->selected),
        ]);
    }
}
