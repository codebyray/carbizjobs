<?php

namespace App\Services;

use App\Support\JobFacets;
use App\Support\JobLocation;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

final class SearchDemand
{
    private const ALIASES = [
        'technician' => 'automotive-technician',
        'mechanic' => 'automotive-technician',
        'auto-mechanic' => 'automotive-technician',
        'automotive-mechanic' => 'automotive-technician',
        'auto-technician' => 'automotive-technician',
        'diesel-mechanic' => 'diesel-technician',
        'lube-tech' => 'lube-technician',
        'sales-manager' => 'sales-management',
        'sales-consultant' => 'vehicle-sales',
        'service-manager' => 'service-management',
        'service-writer' => 'service-advisor',
        'parts-manager' => 'parts-management',
        'detailer' => 'detailing',
        'body-technician' => 'body-repair',
    ];

    public static function record(JobFacets $facets, JobLocation $location, string $keywords, string $radius, int $total): void
    {
        $request = request();
        $filters = array_filter($facets->selected);
        $keywords = Str::lower(Str::squish(mb_substr($keywords, 0, 100)));
        if ((! $filters && $keywords === '' && ! $location->summary)
            || $request->isMethod('head') || $request->prefetch() || $request->user()?->can('admin.access')
            || preg_match('/bot\b|crawler|spider|preview|slurp/i', (string) $request->userAgent())) {
            return;
        }

        try {
            // A short-lived opaque cache key suppresses refreshes without putting identities in analytics.
            $criteria = [$keywords, Str::lower($location->summary), $location->hasDistance() ? $radius : '', $filters];
            $key = hash_hmac('sha256', serialize($criteria), session()->getId());
            if (! Cache::add('board-search:'.$key, true, 300)) {
                return;
            }

            [$department, $category] = self::topic($facets, $keywords);
            $states = $filters['states'] ?? [];
            [$state, $city] = $location->market() ?? [count($states) === 1 ? array_key_first($states) : '', ''];
            $group = [
                'day' => now('UTC')->toDateString(), 'state_code' => $state, 'city' => $city,
                'department' => $department, 'category' => $category,
            ];
            $counts = [
                'searches' => 1, 'no_results' => (int) ($total === 0),
                'limited' => (int) ($total === 1 || $total === 2), 'matches' => $total,
            ];

            $updates = [];
            foreach ($counts as $column => $amount) {
                $updates[$column] = DB::raw("search_daily_totals.$column + $amount");
            }
            DB::table('search_daily_totals')->upsert([$group + $counts], array_keys($group), $updates);
        } catch (Throwable $error) {
            // An analytics outage must not block public job searches.
            Log::warning('Could not update daily search totals.', ['exception_type' => $error::class]);
        }
    }

    private static function topic(JobFacets $facets, string $keywords): array
    {
        $departments = $facets->selected['department'];
        $keyword = Str::slug($keywords);
        $category = array_key_first($facets->selected['category']) ?? self::ALIASES[$keyword] ?? $keyword;
        if (isset($facets->options['category'][$category])) {
            return [$facets->departmentFor($category), $facets->options['category'][$category]];
        }

        $department = count($departments) === 1 ? reset($departments) : ($facets->options['department'][$keyword] ?? '');

        return [$department, ''];
    }
}
