<?php

namespace App\Http\Controllers\Employer;

use App\Services\EmployerAnalytics;
use App\Services\ListingEvents;
use App\Services\ListingInsights;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

final class AnalyticsController
{
    public function __invoke(Request $request): View
    {
        $input = $request->validate([
            'days' => 'sometimes|integer|in:7,30,90',
            'company' => 'nullable|integer|min:1',
            'listing' => 'nullable|integer|min:1',
        ]);
        $owner = $request->user();
        $days = (int) ($input['days'] ?? 30);
        $companies = $owner->employers()->withCount('followers')->orderBy('name')->get();
        $company = isset($input['company']) ? $companies->find($input['company']) ?? abort(404) : null;
        $listing = isset($input['listing']) ? $owner->jobListings()
            ->when($company, fn ($q) => $q->where('job_listings.employer_id', $company->id))
            ->where('job_listings.id', $input['listing'])->firstOrFail() : null;
        $scope = $company ?? ($listing ? $companies->find($listing->employer_id) : null);
        $analytics = new EmployerAnalytics($owner, $days, $scope?->id, $listing?->id);

        return view('employer.analytics', $analytics->report() + [
            'insight' => $listing ? (ListingInsights::forJobs([$listing])[$listing->id] ?? null) : null,
            'metrics' => EmployerAnalytics::METRICS,
            'sourceLabels' => ListingEvents::SOURCES,
            'days' => $days, 'start' => $analytics->start, 'end' => $analytics->end->subDay(),
            'companies' => $companies, 'company' => $scope, 'listing' => $listing,
            'followers' => $scope?->followers_count ?? $companies->sum('followers_count'),
            'comparison' => $listing ? null : $analytics->comparison(),
        ]);
    }
}
