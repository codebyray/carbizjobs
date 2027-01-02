<?php

namespace App\Livewire;

use App\Enums\PromotionType;
use App\Models\ExternalJob;
use App\Models\JobListing;
use App\Models\JobPromotion;
use App\Models\JobSource;
use App\Models\ListingView;
use App\Models\SavedJob;
use App\Services\AutomotiveMatch;
use App\Services\Feeds\LiveJobSearch;
use App\Services\RecommendationHistory;
use App\Services\SearchDemand;
use App\Support\JobFacets;
use App\Support\JobLocation;
use App\Support\JobSearch;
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

    // Request-local so pagination, bookmarks and incidental renders cannot log another search.
    private bool $measureSearch = false;

    #[Locked]
    public bool $allJobs = false;

    #[Locked]
    public ?string $landingFilter = null;

    #[Locked]
    public array $breadcrumbs = [];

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
    public string $experience = '';

    #[Url]
    public string $hours = '';

    #[Url]
    public string $certifications = '';

    #[Url]
    public string $compensation = '';

    #[Url]
    public string $schedule = '';

    #[Url]
    public string $weekends = '';

    #[Url]
    public string $benefits = '';

    #[Url]
    public string $program = '';

    #[Url]
    public string $campus = '';

    #[Url]
    public string $sort = 'newest';

    public function mount(?string $departmentSlug = null, ?string $categorySlug = null, array $breadcrumbs = []): void
    {
        $this->measureSearch = request()->routeIs('home', 'jobs.index', 'jobs.department', 'jobs.category')
            && ! request()->hasAny(['directPage', 'partnerPage']);

        $this->breadcrumbs = $breadcrumbs;
        if ($categorySlug !== null) {
            $this->landingFilter = 'category';
            $this->category = $categorySlug;
        } elseif ($departmentSlug !== null) {
            $this->landingFilter = 'department';
            $this->department = $departmentSlug;
        }
    }

    public function updated(string $name): void
    {
        if (in_array($name, JobSearch::FILTERS, true) || ($name === 'radius' && trim($this->location) !== '')) {
            $this->measureSearch = true;
        }
        if (! str_starts_with($name, 'paginators.')) {
            $this->resetListingPages();
        }
        $this->syncLandingPage($name);
    }

    private function syncLandingPage(?string $field = null): void
    {
        $changesPath = match ($field) {
            'category' => true,
            'department' => $this->allJobs && $this->landingFilter !== 'category',
            null => $this->landingFilter !== null,
            default => false,
        };
        if (! $changesPath) {
            return;
        }

        // A change of landing page needs a new heading, canonical URL and search metadata.
        $filters = $this->boardQuery();
        if ($this->landingFilter || JobSearch::boardRoute($filters) !== 'jobs.index') {
            $this->measureSearch = false;
            $this->redirect(JobSearch::url($filters));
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
            $radius = JobLocation::jobRadius($this->radius);

            return ['jobs' => $search->search($source, mb_substr($this->keywords, 0, 100), mb_substr($this->location, 0, 100), $radius)];
        } catch (\Throwable) {
            return ['error' => 'The partner search is unavailable. Please try again later.'];
        }
    }

    public function search(): void
    {
        $this->measureSearch = true;
        $this->keywords = trim(mb_substr($this->keywords, 0, 100));
        $this->location = trim(mb_substr($this->location, 0, 100));

        $user = auth()->user();
        if ($user?->can(['candidate-portal', 'jobs.view']) && ($user->recommendation_preferences['use_history'] ?? false)) {
            RecommendationHistory::recordBoardSearch($user, $this->only(JobSearch::FILTERS) + [
                'q' => $this->keywords, 'location' => $this->location, 'radius' => $this->radius,
            ]);
        }
        $this->resetListingPages();
    }

    public function removeFilter(string $field, string $value = ''): void
    {
        if (in_array($field, JobSearch::FILTERS, true)) {
            $this->measureSearch = true;
            $this->$field = $field === 'campus' ? '' : implode(',', array_diff(explode(',', $this->$field), [$value]));
        } elseif (in_array($field, ['keywords', 'location'], true)) {
            $this->measureSearch = true;
            $this->reset($field);
        }
        $this->resetListingPages();
        $this->syncLandingPage($field);
    }

    public function clearFilters(): void
    {
        $this->reset('keywords', 'location', 'radius', 'sort', ...JobSearch::FILTERS);
        $this->resetListingPages();
        $this->syncLandingPage();
    }

    #[Renderless]
    public function recordView(int $id, string $kind = 'direct'): void
    {
        $job = match ($kind) {
            'direct' => JobListing::visible()->with('employer')->find($id),
            'partner' => ExternalJob::visible()->find($id),
            default => null,
        };
        if ($job) {
            ListingView::record(request(), $job, 'search');
        }
    }

    public function setSaved(string $kind, int $id, bool $save): void
    {
        SavedJob::setForCandidate($kind, $id, $save, 'search');
        $this->dispatch('board-toast', message: SavedJob::notice($save));
    }

    private function boardQuery(): array
    {
        return array_filter($this->only(JobSearch::FILTERS) + [
            'q' => $this->keywords,
            'location' => $this->location,
            'radius' => $this->radius !== JobLocation::DEFAULT_MILES ? $this->radius : '',
            'sort' => $this->sort !== 'newest' ? $this->sort : '',
        ], fn ($value) => $value !== '');
    }

    public function render(): View
    {
        $location = new JobLocation($this->location, $this->radius);
        if ($this->sort === 'nearest' && ! $location->hasDistance()) {
            $this->reset('sort');
        }
        $facets = new JobFacets($this->only(JobSearch::FILTERS));
        $direct = JobSearch::filter(JobListing::visible(), $location, $facets, $this->keywords, $this->sort);
        $partners = JobSearch::filter(ExternalJob::visible()->with('source:id,name,slug,attribution'), $location, $facets, $this->keywords, $this->sort);

        if (auth()->user()?->can(['candidate-portal', 'jobs.saved.view'])) {
            foreach ([$direct, $partners] as $query) {
                $query->withExists(['saves as is_saved' => fn ($q) => $q->where('user_id', auth()->id())]);
            }
        }

        if (auth()->user()?->can(['candidate-portal', 'applications.own.view'])) {
            $direct->withExists(['submissions as has_applied' => fn ($q) => $q->where('user_id', auth()->id())]);
        }

        AutomotiveMatch::onBoard(auth()->user(), $direct, $partners);

        // Start with active purchases and exclude only the IDs displayed on the rail.
        $placements = JobPromotion::active(PromotionType::Featured)
            ->join('job_orders', 'job_orders.id', '=', 'job_promotions.job_order_id')
            ->select('job_orders.job_listing_id');
        $featuredJobs = (clone $direct)->whereIn('job_listings.id', $placements)->get();
        if ($featuredJobs->isNotEmpty()) {
            $direct->whereIntegerNotInRaw('job_listings.id', $featuredJobs->modelKeys());
        }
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

        $directJobs = $direct
            ->withExists(['promotions as highlighted' => fn (Builder $q) => $q->active(PromotionType::Highlighted)])
            ->paginate(10, pageName: 'directPage', total: max(0, $facets->totalFor(JobListing::class) - $featuredJobs->count()));
        $partnerJobs = $partners->paginate(10, pageName: 'partnerPage', total: $facets->totalFor(ExternalJob::class));

        $visibleDirect = $featuredJobs->concat($directJobs->items());
        $visibleDirect->load(['employer' => fn ($q) => $q->select('id', 'name', 'profile_slug', 'logo_path', 'website')->withFoundingBadge()->withBusinessBadge()]);
        $facets->attachEmploymentTypes($visibleDirect);
        $facets->attachEmploymentTypes($partnerJobs);

        if ($this->measureSearch) {
            $this->measureSearch = false;
            SearchDemand::record($facets, $location, $this->keywords, $this->radius,
                $featuredJobs->count() + $directJobs->total() + $partnerJobs->total());
        }

        return view('livewire.job-board', [
            'liveProviders' => array_filter($facets->advanced()) ? [] : JobSource::liveProviders(),
            'boardQuery' => $this->boardQuery(),
            'area' => $location,
            'distances' => JobLocation::JOB_DISTANCES,
            'facets' => $facets,
            'featured' => $featuredJobs,
            'direct' => $directJobs,
            'partners' => $partnerJobs,
            'filtered' => $this->keywords !== '' || $this->location !== '' || array_filter($facets->selected),
        ]);
    }
}
