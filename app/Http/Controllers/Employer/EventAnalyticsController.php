<?php

namespace App\Http\Controllers\Employer;

use App\Models\Employer;
use App\Models\HiringEvent;
use App\Services\CompanyEntitlements;
use App\Services\EventAnalytics;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Pagination\LengthAwarePaginator;

final class EventAnalyticsController
{
    public function __invoke(Request $request): Response
    {
        $input = $request->validate([
            'company' => 'nullable|integer|min:1', 'event' => 'nullable|integer|min:1',
            'days' => 'sometimes|integer|in:7,30,90,365', 'page' => 'sometimes|integer|min:1',
        ]);
        $owner = $request->user();
        $companies = Employer::hiringFor($owner)->where('user_id', $owner->id)->orderBy('name')->orderBy('id')
            ->get(['id', 'user_id', 'name', 'status'])->keyBy('id');
        $published = HiringEvent::ownedBy($owner)->whereNotNull('published_at')->whereNull('cancelled_at')
            ->latest('starts_at')->latest('id')->select(['id', 'employer_id', 'title', 'starts_at', 'ends_at', 'timezone', 'accept_rsvps', 'capacity']);
        $event = isset($input['event']) ? (clone $published)->findOrFail($input['event']) : null;
        $companyId = $input['company'] ?? $event?->employer_id;
        $company = $companyId ? $companies->find($companyId) ?? abort(404) : $companies->first();
        abort_if($event && $event->employer_id !== $company?->id, 404);

        $days = (int) ($input['days'] ?? 30);
        $end = now('UTC')->toImmutable();
        $start = $end->startOfDay()->subDays($days - 1);
        $events = $company ? $published->where('employer_id', $company->id)->get()->keyBy('id') : collect();
        $selected = $event ? $events->only([$event->id]) : $events->filter(fn ($item) => $item->starts_at->betweenIncluded($start, $end));
        $report = $company && (new CompanyEntitlements($company))->allows('advanced_analytics')
            ? (new EventAnalytics($owner, $company))->report($selected->pluck('id')->all()) : null;
        $page = min($request->integer('page', 1), max(1, (int) ceil($selected->count() / 10)));
        $comparison = new LengthAwarePaginator($selected->forPage($page, 10), $selected->count(), 10, $page, [
            'path' => route('employer.analytics.events'), 'fragment' => 'comparison', 'query' => ['days' => $days, 'company' => $company?->id],
        ]);
        $listing = null;

        return response()->view('employer.events.analytics', compact('companies', 'company', 'listing', 'event', 'events', 'days', 'start', 'end', 'report', 'comparison'))
            ->header('Cache-Control', 'private, no-store');
    }
}
