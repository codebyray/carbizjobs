<?php

namespace App\Http\Controllers\Employer;

use App\Models\Employer;
use App\Models\JobListing;
use App\Services\CompanyEntitlements;
use App\Services\RecruitingAnalytics;
use App\Services\RecruitingInsights;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

final class RecruitingAnalyticsController
{
    public function __invoke(Request $request): View
    {
        $input = $request->validate([
            'days' => 'sometimes|integer|in:7,30,90,365',
            'company' => 'nullable|integer|min:1',
            'listing' => 'nullable|integer|min:1',
            'by' => 'sometimes|in:company,listing',
            'page' => 'sometimes|integer|min:1|max:100000',
        ]);
        $owner = $request->user();
        $companies = Employer::hiringFor($owner)
            ->orderBy('name')->get(['id', 'name', 'status', 'user_id'])->keyBy('id');
        $jobs = JobListing::whereIn('employer_id', $companies->modelKeys())
            ->orderBy('job_listings.title')->get(['job_listings.id', 'job_listings.employer_id', 'job_listings.title'])->keyBy('id');
        $listing = isset($input['listing']) ? $jobs->find($input['listing']) ?? abort(404) : null;
        $companyId = $input['company'] ?? $listing?->employer_id;
        $company = $companyId ? $companies->find($companyId) ?? abort(404) : null;
        abort_if($listing && $listing->employer_id !== $company?->id, 404);

        $days = (int) ($input['days'] ?? 30);
        $end = now('UTC');
        $start = $end->startOfDay()->subDays($days - 1);
        $report = (new RecruitingAnalytics($owner, $start, $end, $company?->id, $listing?->id))->report();
        $insights = $company && (new CompanyEntitlements($company))->allows('advanced_analytics')
            ? (new RecruitingInsights)->report($owner, $company, $listing, $start, $end, $days)
            : null;
        $by = $company ? 'listing' : ($input['by'] ?? 'company');
        $filters = array_filter(['days' => $days, 'company' => $company?->id, 'listing' => $listing?->id, 'by' => $by]);
        $rows = collect($report['breakdown'][$by])->sortByDesc('entries');
        $page = min((int) ($input['page'] ?? 1), max(1, (int) ceil($rows->count() / 10)));
        $comparison = new LengthAwarePaginator($rows->forPage($page, 10), $rows->count(), 10, $page, [
            'path' => route('employer.analytics.recruiting'), 'query' => $filters,
        ]);
        unset($report['breakdown']);

        return view('employer.recruiting', $report + compact('insights', 'start', 'end', 'days', 'companies', 'company', 'jobs', 'listing', 'filters', 'by', 'comparison'));
    }
}
