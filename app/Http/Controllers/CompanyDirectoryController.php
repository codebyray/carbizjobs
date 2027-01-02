<?php

namespace App\Http\Controllers;

use App\Enums\BusinessType;
use App\Models\Employer;
use App\Models\EmployerReputation;
use App\Models\JobListing;
use App\Services\EmployerDiscoveryTraffic;
use App\Support\EmployerDiscovery;
use App\Support\JobLocation;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

final class CompanyDirectoryController
{
    public function __invoke(Request $request): View
    {
        $page = $request->integer('page', 1);
        abort_if($page < 1 || $page > 100000, 404);

        $input = function (string $key) use ($request): string {
            $value = $request->query($key);

            return is_string($value) ? trim(mb_substr($value, 0, 100)) : '';
        };
        $search = $input('q');
        $location = $input('location');
        $radius = in_array($input('radius'), array_map('strval', JobLocation::DISTANCES), true)
            ? $input('radius') : JobLocation::DEFAULT_MILES;
        $area = new JobLocation($location, $radius);
        $type = BusinessType::tryFrom($input('type'));
        $discovery = new EmployerDiscovery($request->query());
        $sort = in_array($input('sort'), ['openings', 'newest', 'rating'], true) ? $input('sort') : 'name';

        // Use the same opening for the title and location match, including the card previews.
        $terms = preg_split('/\s+/u', $search, 8, PREG_SPLIT_NO_EMPTY);
        $match = function (Builder $jobs) use ($area, $terms, $discovery) {
            $area->apply($jobs);
            $discovery->applyToJobs($jobs);
            foreach (array_unique($terms) as $term) {
                $like = '%'.strtr($term, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
                $jobs->where(fn ($query) => $query->whereRaw("title LIKE ? ESCAPE '!'", [$like])
                    ->orWhereHas('employer', fn ($company) => $company->whereRaw("name LIKE ? ESCAPE '!'", [$like])));
            }
        };

        $openings = JobListing::publiclyAttributed();
        $match($openings);
        $totals = $openings->selectRaw('employer_id, count(*) as openings, max(published_at) as newest')->groupBy('employer_id');

        $companies = Employer::query()
            ->joinSub($totals, 'hiring', 'hiring.employer_id', '=', 'employers.id')
            ->select(['employers.id', 'employers.user_id', 'name', 'profile_slug', 'business_type', 'logo_path', 'hiring.openings'])
            ->withFoundingBadge()->withBusinessBadge()
            ->when($request->user()?->can(['candidate-portal', 'job-alerts.own.view']), fn ($query) => $query
                ->withExists(['followers as is_followed' => fn ($q) => $q->where('user_id', $request->user()->id)]))
            ->when($type, fn ($query) => $query->where('business_type', $type))
            ->with(['publicOpenings' => function ($jobs) use ($match) {
                $match($jobs->getQuery());
                $jobs->select(['id', 'employer_id', 'title', 'workplace', 'eligible_states', 'city', 'state_code'])
                    ->latest('published_at')->latest('id')->limit(2);
            }])
            ->tap(fn ($query) => $discovery->applyToCompanies($query, $sort))
            ->when(in_array($sort, ['openings', 'newest'], true), fn ($query) => $query->orderByDesc('hiring.'.$sort))
            ->orderBy('name')->orderBy('employers.id')
            ->paginate(12, page: $page);

        abort_if($page > 1 && $companies->isEmpty(), 404);
        $filters = array_filter([
            'q' => $search,
            'location' => $location,
            'radius' => $location !== '' && $radius !== JobLocation::DEFAULT_MILES ? $radius : null,
            'type' => $type?->value,
            'sort' => $sort !== 'name' ? $sort : null,
        ], fn ($value) => filled($value)) + $discovery->filters;
        $companies->appends($filters)->fragment('results');

        $canonical = route('companies.index', ! $filters && $page > 1 ? ['page' => $page] : []);
        $indexable = ! $filters && $companies->isNotEmpty() && JobListing::discoverable()->where('is_confidential', false)->exists();

        $reputations = EmployerReputation::publishedFor($companies->pluck('id')->all());

        EmployerDiscoveryTraffic::shown($request, 'directory', $companies, $discovery);

        return view('companies', compact('companies', 'discovery', 'reputations', 'search', 'location', 'radius', 'area', 'type', 'sort', 'filters', 'canonical', 'indexable'));
    }
}
