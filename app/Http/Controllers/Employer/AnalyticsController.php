<?php

namespace App\Http\Controllers\Employer;

use App\Enums\EmployerStatus;
use App\Services\EmployerAnalytics;
use App\Services\EmployerDigest;
use App\Services\ListingEvents;
use App\Services\ListingInsights;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class AnalyticsController
{
    public function __invoke(Request $request): View|RedirectResponse
    {
        $input = $request->validate([
            'week' => 'sometimes|date_format:Y-m-d|prohibits:days',
            'days' => 'sometimes|integer|in:7,30,90',
            'company' => 'nullable|integer|min:1',
            'listing' => 'nullable|integer|min:1',
        ]);
        $owner = $request->user();
        $week = isset($input['week']) ? CarbonImmutable::parse($input['week'], 'UTC') : null;
        if ($week && (! $week->isMonday() || $week > EmployerDigest::latestWeek())) {
            throw ValidationException::withMessages(['week' => 'Select the Monday of a completed reporting week.']);
        }
        if ($week && $week->subWeek() < CarbonImmutable::today('UTC')->subDays(179)) {
            return to_route('employer.analytics')->with('notice', 'That comparison is outside the 180-day reporting history. Showing recent activity.');
        }
        $days = $week ? 7 : (int) ($input['days'] ?? 30);
        $companies = $owner->employers()->when($week, fn ($q) => $q->where('status', EmployerStatus::Active))
            ->withCount('followers')->orderBy('name')->get();
        $company = isset($input['company']) ? $companies->find($input['company']) ?? abort(404) : null;
        $listing = isset($input['listing']) ? $owner->jobListings()
            ->when($week, fn ($q) => $q->withoutSamples()->where('employers.status', EmployerStatus::Active))
            ->when($company, fn ($q) => $q->where('job_listings.employer_id', $company->id))
            ->where('job_listings.id', $input['listing'])->firstOrFail() : null;
        $scope = $company ?? ($listing ? $companies->find($listing->employer_id) : null);
        $analytics = new EmployerAnalytics($owner, $days, $scope?->id, $listing?->id, $week);

        return view('employer.analytics', $analytics->report() + [
            'week' => $week?->toDateString(),
            'insight' => $listing ? (ListingInsights::forJobs([$listing], $week?->addWeek())[$listing->id] ?? null) : null,
            'metrics' => EmployerAnalytics::METRICS,
            'applications' => $owner->can('applications.own.view') ? $analytics->applications() : null,
            'sourceLabels' => ListingEvents::SOURCES,
            'days' => $days, 'start' => $analytics->start, 'end' => $analytics->end->subDay(),
            'companies' => $companies, 'company' => $scope, 'listing' => $listing,
            'followers' => $week ? $analytics->newFollowers() : ($scope?->followers_count ?? $companies->sum('followers_count')),
            'comparison' => $listing ? null : $analytics->comparison(),
        ]);
    }
}
