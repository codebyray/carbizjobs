<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\JobCategory;
use App\Models\State;
use App\Support\JobSearch;
use App\Support\RegionalJobs;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

final class JobDirectoryController
{
    private const PER_PAGE = 20;

    public function locations(Request $request): Response
    {
        $states = RegionalJobs::states();
        $canonical = route('jobs.locations');
        $indexable = $states->count() >= 2 && ! $request->query();

        return $this->render('locations', compact('states', 'canonical', 'indexable'));
    }

    public function __invoke(Request $request): Response|RedirectResponse
    {
        $params = $request->route()->parameters();
        $category = null;
        if (isset($params['category'])) {
            $category = JobCategory::whereSlug($params['category'])->where('is_active', true)
                ->whereHas('department', fn ($q) => $q->where('is_active', true))->firstOrFail();
            abort_unless($params['category'] === $category->slug, 404);
        }

        if (! isset($params['state'])) {
            return $this->board($request, $category);
        }

        $page = filter_var($request->query('page', 1), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => 100000],
        ]);
        abort_unless($page, 404);

        $query = RegionalJobs::listings();
        $heading = 'Automotive jobs';
        $filters = [];
        $crumbs = [route('jobs.index') => 'Find jobs'];
        $indexable = ! array_diff_key($request->query(), ['page' => true]);

        if ($category) {
            $query->where('job_category_id', $category->id);
            $heading = $category->name.' jobs';
            $filters['category'] = $category->slug;
        }

        $state = State::all()->first(fn ($state) => Str::slug($state->name) === $params['state']);
        abort_unless($state, 404);
        $statewide = RegionalJobs::inventory([$state->code])[$state->code] ?? null;
        $region = isset($params['city']) ? ($statewide['cities'][$params['city']] ?? null) : $statewide;
        abort_unless($region, 404);
        $query->where('state_code', $state->code);
        $location = $state->name;
        $route = $request->route()->getName();
        $topic = $params['category'] ?? $params['department'] ?? null;
        $bucket = $this->bucket($region, $params);
        abort_unless($bucket && $page <= ceil($bucket['count'] / self::PER_PAGE), 404);

        if ($request->routeIs('jobs.category.legacy')) {
            return redirect()->to(url()->query(route('jobs.category.place', $params), $request->query()), 301);
        }

        if (isset($params['city'])) {
            $query->whereIn('city', array_values($region['names']));
            $location = $region['all']['label'].', '.$state->code;
            $filters['radius'] = '0';
        }
        if (isset($params['department'])) {
            $slug = $params['department'];
            $query->whereHas('category', fn ($q) => $q->where('is_active', true)
                ->whereHas('department', fn ($dept) => $dept->where('is_active', true)->where('slug', $slug)));
            $heading = $slug === 'technicians' ? 'Automotive technician jobs' : $bucket['label'].' jobs';
            $filters['department'] = $slug;
        }

        if ($topic) {
            $crumbs[route($category ? 'jobs.category' : 'jobs.department', $topic)] = $heading;
        } else {
            $crumbs[route('jobs.locations')] = 'Locations';
        }
        if (isset($params['city'])) {
            $crumbs[route($route, array_diff_key($params, ['city' => true]))] = $state->name;
        }
        $filters['location'] = $location;
        $heading .= ' in '.$location;
        $indexable = $indexable && RegionalJobs::qualifies($bucket, isset($params['department']));
        $sections = $this->explore($region, $params, $route, $location);

        $jobs = $query->with(['employer' => fn ($q) => $q->withFoundingBadge()->withBusinessBadge(), 'employmentType'])
            ->latest('published_at')->orderByDesc('id')->paginate(self::PER_PAGE, page: $page, total: $bucket['count']);
        abort_if($jobs->isEmpty(), 404);
        $canonical = route($route, $params + ($page > 1 ? ['page' => $page] : []));
        $title = $heading.($page > 1 ? ' · Page '.$page : '');
        $crumbs[$canonical] = $title;
        $breadcrumbs = $this->breadcrumbs($crumbs);

        return $this->render('directory', compact('jobs', 'heading', 'title', 'filters', 'canonical', 'indexable', 'sections', 'breadcrumbs'));
    }

    private function board(Request $request, ?JobCategory $category): Response|RedirectResponse
    {
        $department = null;
        if (($slug = $request->route('department')) !== null) {
            $department = Department::where('is_active', true)->whereSlug($slug)->firstOrFail();
        }

        // A path parameter wins over a repeated filter. Preserve the remaining search and campaign parameters.
        $filters = $request->query();
        if ($department) {
            $filters['department'] = $department->slug;
        }
        if ($request->query->has('category') && ($category || JobSearch::boardRoute($filters) === 'jobs.category')) {
            $target = route('jobs.category', $category?->slug ?? $filters['category']);
            unset($filters['category']);

            return redirect()->to(url()->query($target, $filters), 301);
        }

        $breadcrumbs = [];
        if ($category) {
            $breadcrumbs = $this->breadcrumbs([
                route('jobs.index') => 'Find jobs',
                route('jobs.department', $category->department->slug) => $category->department->name,
                route('jobs.category', $category->slug) => $category->name,
            ]);
        }

        $topic = $category ?? $department;
        $indexable = ! $request->query() && (! $topic || $topic->jobListings()->discoverable()->exists());

        $data = compact('department', 'category', 'indexable', 'breadcrumbs');

        return $category ? $this->render('welcome', $data) : response()->view('welcome', $data);
    }

    private function breadcrumbs(array $crumbs): array
    {
        $breadcrumbs = [];
        foreach ($crumbs as $url => $label) {
            $breadcrumbs[] = ['@type' => 'ListItem', 'position' => count($breadcrumbs) + 1, 'name' => $label, 'item' => $url];
        }

        return $breadcrumbs;
    }

    private function render(string $view, array $data): Response
    {
        $response = response()->view($view, $data);
        if (! $data['indexable']) {
            $response->headers->set('X-Robots-Tag', 'noindex, follow');
        }

        return $response;
    }

    private function bucket(array $region, array $params): ?array
    {
        return match (true) {
            isset($params['department']) => $region['departments'][$params['department']] ?? null,
            isset($params['category']) => $region['categories'][$params['category']] ?? null,
            default => $region['all'],
        };
    }

    private function explore(array $region, array $params, string $route, string $location): array
    {
        $place = array_intersect_key($params, ['state' => true, 'city' => true]);
        $links = [];
        if (isset($params['department']) || isset($params['category'])) {
            $links['In this area'][route('jobs.place', $place)] = ['label' => 'All jobs in '.$location, 'count' => $region['all']['count']];
        }
        foreach ($region['cities'] ?? [] as $city => $group) {
            $bucket = $this->bucket($group, $params);
            if ($bucket) {
                $links['Jobs by city'][route($route, $params + ['city' => $city])] = [
                    'label' => $group['all']['label'], 'count' => $bucket['count'],
                ];
            }
        }
        foreach ($region['departments'] ?? [] as $slug => $bucket) {
            if ($slug !== ($params['department'] ?? null)) {
                $links['Departments'][route('jobs.department.place', ['department' => $slug] + $place)] = $bucket;
            }
        }
        foreach ($region['categories'] ?? [] as $slug => $bucket) {
            if ($slug !== ($params['category'] ?? null)
                && (! isset($params['department']) || $bucket['department'] === $params['department'])) {
                $links['Job categories'][route('jobs.category.place', ['category' => $slug] + $place)] = $bucket;
            }
        }

        return collect($links)->map(fn ($rows) => collect($rows)->sortByDesc('count')->take(12))->all();
    }
}
