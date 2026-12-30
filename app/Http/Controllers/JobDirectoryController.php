<?php

namespace App\Http\Controllers;

use App\Models\JobCategory;
use App\Models\JobListing;
use App\Models\State;
use App\Support\RegionalJobs;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

final class JobDirectoryController
{
    public function locations(Request $request): Response
    {
        $states = RegionalJobs::states();
        $canonical = route('jobs.locations');
        $indexable = $states->count() >= 2 && ! $request->query();

        return $this->render('locations', compact('states', 'canonical', 'indexable'));
    }

    public function __invoke(Request $request): Response
    {
        $params = $request->route()->parameters();
        $page = filter_var($request->query('page', 1), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => 100000],
        ]);
        abort_unless($page, 404);

        $query = isset($params['state']) ? RegionalJobs::listings() : JobListing::discoverable();
        $heading = 'Automotive jobs';
        $filters = $sections = [];
        $crumbs = [route('jobs.index') => 'Find jobs'];
        $indexable = ! array_diff_key($request->query(), ['page' => true]);

        if (isset($params['category'])) {
            $category = JobCategory::whereSlug($params['category'])->where('is_active', true)
                ->whereHas('department', fn ($q) => $q->where('is_active', true))->firstOrFail();
            abort_unless($params['category'] === $category->slug, 404);
            $query->where('job_category_id', $category->id);
            $heading = $category->name.' jobs';
            $filters['category'] = $category->slug;
        }

        if (isset($params['state'])) {
            $state = State::all()->first(fn ($state) => Str::slug($state->name) === $params['state']);
            abort_unless($state, 404);
            $statewide = RegionalJobs::inventory([$state->code])[$state->code] ?? null;
            $region = isset($params['city']) ? ($statewide['cities'][$params['city']] ?? null) : $statewide;
            abort_unless($region, 404);
            $query->where('state_code', $state->code);
            $location = $state->name;
            $crumbs[route('jobs.locations')] = 'Locations';
            $place = ['state' => $params['state']];
            $bucket = $region['all'];
            if (isset($params['city'])) {
                $crumbs[route('jobs.place', $place)] = $state->name;
                $place['city'] = $params['city'];
                $query->whereIn('city', array_values($region['names']));
                $location = $region['all']['label'].', '.$state->code;
                $filters['radius'] = '0';
            }
            if (isset($params['department'])) {
                $slug = $params['department'];
                $bucket = $region['departments'][$slug] ?? null;
                abort_unless($bucket, 404);
                $query->whereHas('category', fn ($q) => $q->where('is_active', true)
                    ->whereHas('department', fn ($dept) => $dept->where('is_active', true)->where('slug', $slug)));
                $heading = $slug === 'technicians' ? 'Automotive technician jobs' : $bucket['label'].' jobs';
                $filters['department'] = $slug;
                $crumbs[route('jobs.place', $place)] = $location;
            } elseif (isset($category)) {
                $bucket = $region['categories'][$category->slug] ?? null;
                abort_unless($bucket, 404);
                $crumbs[route('jobs.place', $place)] = $location;
            }
            $filters['location'] = $location;
            $heading .= ' in '.$location;
            $indexable = $indexable && RegionalJobs::qualifies($bucket, isset($params['department']));
            $sections = $this->explore($region, $place, $params);
        }

        $jobs = $query->with(['employer' => fn ($q) => $q->withFoundingBadge(), 'employmentType'])
            ->latest('published_at')->orderByDesc('id')->paginate(20, page: $page);
        abort_if($jobs->isEmpty(), 404);
        $canonical = route($request->route()->getName(), $params + ($page > 1 ? ['page' => $page] : []));
        $title = $heading.($page > 1 ? ' · Page '.$page : '');
        $crumbs[$canonical] = $title;
        $breadcrumbs = [];
        foreach ($crumbs as $url => $label) {
            $breadcrumbs[] = ['@type' => 'ListItem', 'position' => count($breadcrumbs) + 1, 'name' => $label, 'item' => $url];
        }

        return $this->render('directory', compact('jobs', 'heading', 'title', 'filters', 'canonical', 'indexable', 'sections', 'breadcrumbs'));
    }

    private function render(string $view, array $data): Response
    {
        $response = response()->view($view, $data);
        if (! $data['indexable']) {
            $response->headers->set('X-Robots-Tag', 'noindex, follow');
        }

        return $response;
    }

    private function explore(array $region, array $place, array $params): array
    {
        $links = [];
        foreach ($region['departments'] ?? [] as $slug => $bucket) {
            if ($slug !== ($params['department'] ?? null)) {
                $links['Departments'][route('jobs.department.place', ['department' => $slug] + $place)] = $bucket;
            }
        }
        foreach ($region['cities'] ?? [] as $city => $group) {
            if (isset($params['department'])) {
                $bucket = $group['departments'][$params['department']] ?? null;
                if ($bucket) {
                    $bucket['label'] = $group['all']['label'];
                    $links['Cities'][route('jobs.department.place', $params + ['city' => $city])] = $bucket;
                }
            } else {
                $links['Jobs by city'][route('jobs.place', $place + ['city' => $city])] = $group['all'];
            }
        }

        return collect($links)->map(fn ($rows) => collect($rows)->sortByDesc('count')->take(12))->all();
    }
}
