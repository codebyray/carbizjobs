<?php

namespace App\Http\Controllers;

use App\Enums\EmployerStatus;
use App\Models\Employer;
use App\Models\JobListing;
use App\Services\ResponsivenessAnalytics;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

final class ResponsivenessController
{
    public function __invoke(Request $request): View
    {
        $admin = $request->routeIs('admin.analytics.responsiveness');
        $viewer = $request->user();
        $canCompare = ! $admin || $viewer->can('employers.view');
        $input = $request->validate([
            'days' => 'sometimes|integer|in:7,30,90',
            'company' => 'nullable|integer|min:1',
            'listing' => $admin ? 'prohibited' : 'nullable|integer|min:1',
            'page' => 'sometimes|integer|min:1|max:100000',
        ]);

        $days = (int) ($input['days'] ?? 30);
        $company = $listing = null;
        $companies = $jobs = collect();
        if ($admin) {
            if (isset($input['company'])) {
                abort_unless($canCompare, 403);
                $company = Employer::findOrFail($input['company'], ['id', 'name']);
            }
        } else {
            // A hiring team assignment does not grant access to the owner's response history.
            $companies = $viewer->employers()->where('status', EmployerStatus::Active)
                ->orderBy('name')->get(['id', 'name', 'user_id', 'status'])->keyBy('id');
            $jobs = JobListing::forHiring()->whereIn('employer_id', $companies->modelKeys())
                ->orderBy('title')->get(['id', 'employer_id', 'title'])->keyBy('id');
            if (isset($input['listing'])) {
                $listing = $jobs->find($input['listing']) ?? abort(404);
            }
            $companyId = $input['company'] ?? $listing?->employer_id;
            $company = $companyId ? $companies->find($companyId) ?? abort(404) : null;
            abort_if($listing && $listing->employer_id !== $company?->id, 404);
        }

        $filters = array_filter(['days' => $days, 'company' => $company?->id, 'listing' => $listing?->id]);
        $breakdown = $canCompare && ! $listing && ! ($admin && $company);
        $report = (new ResponsivenessAnalytics($days, $admin ? null : $viewer->id, $company?->id, $listing?->id))->report($breakdown);
        $route = $request->route()->getName();
        $rows = collect($report['groups'])->sortBy([['week', 'desc'], ['waiting', 'desc'], ['eligible', 'desc']]);
        unset($report['groups']);
        $page = min((int) ($input['page'] ?? 1), max(1, (int) ceil($rows->count() / 10)));
        $items = $rows->forPage($page, 10);
        $names = match (true) {
            $admin => Employer::whereKey($items->keys()->all())->pluck('name', 'id'),
            $company !== null => $jobs->pluck('title', 'id'),
            default => $companies->pluck('name', 'id'),
        };
        $comparison = new LengthAwarePaginator($items, $rows->count(), 10, $page, [
            'path' => route($route), 'query' => $filters,
        ]);

        return view('analytics.responsiveness', $report + compact(
            'admin', 'route', 'companies', 'company', 'listing', 'jobs', 'filters', 'comparison', 'names',
        ));
    }
}
