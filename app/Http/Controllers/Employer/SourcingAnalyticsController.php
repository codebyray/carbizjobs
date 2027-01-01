<?php

namespace App\Http\Controllers\Employer;

use App\Models\Employer;
use App\Models\JobListing;
use App\Services\CompanyEntitlements;
use App\Services\SourcingAnalytics;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class SourcingAnalyticsController
{
    public function __invoke(Request $request): Response
    {
        $input = $request->validate([
            'days' => 'sometimes|integer|in:7,30,90,365',
            'company' => 'nullable|integer|min:1',
            'listing' => 'nullable|integer|min:1',
        ]);
        $owner = $request->user();
        $companies = Employer::hiringFor($owner)->where('user_id', $owner->id)->orderBy('name')->orderBy('id')
            ->get(['id', 'user_id', 'name', 'status'])->keyBy('id');
        $jobs = JobListing::whereIn('employer_id', $companies->modelKeys())->orderBy('title')
            ->get(['id', 'title', 'employer_id', 'status', 'expires_at', 'published_at'])->keyBy('id');
        $listing = isset($input['listing']) ? $jobs->find($input['listing']) ?? abort(404) : null;
        $companyId = $input['company'] ?? $listing?->employer_id;
        $company = $companyId ? $companies->find($companyId) ?? abort(404) : $companies->first();
        abort_if($listing && $listing->employer_id !== $company?->id, 404);

        $days = (int) ($input['days'] ?? 30);
        $end = now('UTC');
        $start = $end->startOfDay()->subDays($days - 1);
        $report = $company && (new CompanyEntitlements($company))->allows('advanced_analytics')
            ? (new SourcingAnalytics($owner, $company, $listing?->id, $start, $end))->report()
            : null;

        return response()->view('employer.sourcing', compact('companies', 'company', 'jobs', 'listing', 'days', 'start', 'end', 'report'))
            ->header('Cache-Control', 'private, no-store');
    }
}
