<?php

namespace App\Http\Requests;

use App\Models\Employer;
use App\Models\JobListing;
use App\Services\CompanyEntitlements;
use Illuminate\Foundation\Http\FormRequest;

final class OwnerAnalyticsRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'days' => $this->routeIs('employer.analytics.engagement', 'employer.analytics.screening', 'employer.analytics.distribution', 'employer.analytics.discovery', 'employer.analytics.workforce') ? 'sometimes|integer|in:7,30,90' : 'sometimes|integer|in:7,30,90,365',
            'company' => 'nullable|integer|min:1',
            'listing' => 'nullable|integer|min:1',
        ];
    }

    // Hiring team membership alone does not grant company-wide reporting access.
    public function results(callable $build): array
    {
        $input = $this->validated();
        $owner = $this->user();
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
            ? $build($owner, $company, $listing?->id, $start, $end)
            : null;

        return compact('companies', 'company', 'jobs', 'listing', 'days', 'start', 'end', 'report');
    }
}
