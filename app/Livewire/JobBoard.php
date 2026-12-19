<?php

namespace App\Livewire;

use App\Enums\PromotionType;
use App\Models\Department;
use App\Models\EmploymentType;
use App\Models\ExternalJob;
use App\Models\JobListing;
use App\Support\JobLocation;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class JobBoard extends Component
{
    use WithPagination;

    #[Url(as: 'q')]
    public string $keywords = '';

    #[Url]
    public string $location = '';

    #[Url]
    public string $radius = JobLocation::DEFAULT_MILES;

    #[Url]
    public string $department = '';

    #[Url]
    public string $type = '';

    #[Url]
    public string $workplace = '';

    #[Url]
    public string $posted = '';

    #[Url]
    public string $sort = 'newest';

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

    public function search(): void
    {
        $this->keywords = trim($this->keywords);
        $this->location = trim($this->location);
        $this->resetListingPages();
    }

    public function clearFilters(): void
    {
        $this->reset('keywords', 'location', 'radius', 'department', 'type', 'workplace', 'posted');
        $this->resetListingPages();
    }

    private function filter(Builder $jobs, JobLocation $location): Builder
    {
        $term = trim(mb_substr($this->keywords, 0, 100));
        $location->apply($jobs);

        if ($term !== '') {
            $like = '%'.$term.'%';
            $jobs->where(function (Builder $query) use ($like) {
                $query->where('title', 'like', $like)->orWhere('summary', 'like', $like)
                    ->orWhereHas('category', fn ($q) => $q->where('name', 'like', $like));
                if ($query->getModel() instanceof JobListing) {
                    $query->orWhere(fn ($q) => $q->where('is_confidential', false)
                        ->whereHas('employer', fn ($q) => $q->where('name', 'like', $like)));
                } else {
                    $query->orWhere('company_name', 'like', $like);
                }
            });
        }

        if (in_array($this->posted, ['1', '7', '30'], true)) {
            $jobs->where('published_at', '>=', now()->subDays((int) $this->posted));
        }

        return $jobs->when($this->department !== '', fn ($q) => $q->whereHas('category.department', fn ($q) => $q->whereSlug($this->department)))
            ->when($this->type !== '', fn ($q) => $q->whereHas('employmentType', fn ($q) => $q->whereSlug($this->type)))
            ->when($this->workplace !== '', fn ($q) => $q->where('workplace', $this->workplace))
            ->orderBy('published_at', $this->sort === 'oldest' ? 'asc' : 'desc')
            ->orderByDesc('id');
    }

    public function render(): View
    {
        $location = new JobLocation($this->location, $this->radius);
        $direct = $this->filter(JobListing::visible()->with(['employer', 'employmentType']), $location);
        $featured = fn (Builder $q) => $q->active(PromotionType::Featured);

        return view('livewire.job-board', [
            'area' => $location,
            'distances' => JobLocation::DISTANCES,
            'departments' => Department::where('is_active', true)->orderBy('sort_order')->get(),
            'types' => EmploymentType::where('is_active', true)->orderBy('sort_order')->get(),
            'featured' => (clone $direct)->whereHas('promotions', $featured)->get(),
            'direct' => $direct->whereDoesntHave('promotions', $featured)
                ->withExists(['promotions as highlighted' => fn (Builder $q) => $q->active(PromotionType::Highlighted)])
                ->paginate(10, pageName: 'directPage'),
            'partners' => $this->filter(ExternalJob::visible()->with(['source', 'employmentType']), $location)
                ->paginate(10, pageName: 'partnerPage'),
            'filtered' => collect([$this->keywords, $this->location, $this->department, $this->type, $this->workplace, $this->posted])->contains(fn ($value) => $value !== ''),
        ]);
    }
}
