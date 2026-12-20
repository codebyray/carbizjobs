<?php

namespace App\Http\Controllers;

use App\Enums\Workplace;
use App\Models\JobCategory;
use App\Models\JobListing;
use App\Models\State;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

final class JobDirectoryController
{
    public function __invoke(Request $request): View
    {
        $query = JobListing::discoverable();
        $heading = 'Automotive jobs';
        $filters = [];
        if ($request->route('category') !== null) {
            $category = JobCategory::whereSlug($request->route('category'))->where('is_active', true)
                ->whereHas('department', fn ($q) => $q->where('is_active', true))->firstOrFail();
            $query->where('job_category_id', $category->id);
            $heading = $category->name.' jobs';
            $filters['category'] = $category->slug;
        }
        if ($request->route('state') !== null) {
            $state = State::all()->first(fn ($state) => Str::slug($state->name) === $request->route('state'));
            abort_unless($state, 404);
            $query->where('state_code', $state->code)->where('workplace', '!=', Workplace::Remote);
            $location = $state->name;
            if ($request->route('city') !== null) {
                $cities = (clone $query)->whereNotNull('city')->distinct()->orderBy('city')->pluck('city')
                    ->filter(fn ($city) => Str::slug($city) === $request->route('city'));
                abort_if($cities->isEmpty(), 404);
                $query->whereIn('city', $cities);
                $location = $cities->first().', '.$state->code;
                $filters['radius'] = '0';
            }
            $heading .= ' in '.$location;
            $filters['location'] = $location;
        }

        $page = $request->integer('page', 1);
        abort_if($page < 1 || $page > 100000, 404);
        $jobs = $query->with(['employer', 'employmentType'])->latest('published_at')->orderByDesc('id')->paginate(20, page: $page);
        abort_if($jobs->isEmpty(), 404);
        $canonical = route($request->route()->getName(), $request->route()->parameters() + ($page > 1 ? ['page' => $page] : []));

        return view('directory', compact('jobs', 'heading', 'filters', 'canonical', 'page'));
    }
}
