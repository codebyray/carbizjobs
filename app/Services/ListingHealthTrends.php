<?php

namespace App\Services;

use App\Enums\ListingStatus;
use App\Models\JobListing;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class ListingHealthTrends
{
    public static function report(int $days): array
    {
        $end = CarbonImmutable::now('UTC');
        $start = $end->startOfDay()->subDays($days - 1);
        $prior = $start->subDays($days);
        $range = [$prior, $end];

        // Current terms age out by date. Once a term changes, its actual expiry is kept separately.
        $terms = JobListing::withTrashed()->withoutSamples()->whereIn('status', [ListingStatus::Published, ListingStatus::Expired])
            ->whereBetween('expires_at', $range)
            ->where(fn ($q) => $q->whereNull('deleted_at')->orWhereColumn('deleted_at', '>=', 'expires_at'))
            ->select(['id as listing_id', 'expires_at as expired_at'])->toBase()
            ->union(DB::table('expired_listing_terms')->whereBetween('expired_at', $range)->select('listing_id', 'expired_at'));

        $expired = DB::query()->fromSub($terms, 'terms')->selectRaw('date(expired_at) as day, count(*) as total')
            ->groupByRaw('date(expired_at)')->pluck('total', 'day');
        $reported = DB::table('job_reports')->whereBetween('created_at', $range)
            ->selectRaw('date(created_at) as day, count(*) as total')->groupByRaw('date(created_at)')->pluck('total', 'day');

        $dates = [];
        for ($day = $prior; $day <= $end; $day = $day->addDay()) {
            $dates[$day->toDateString()] = $day->format('M j');
        }

        $metrics = [];
        foreach (['expired' => ['Expired listings', $expired], 'reports' => ['Job reports', $reported]] as $key => [$label, $counts]) {
            $values = array_map(fn ($day) => (int) ($counts[$day] ?? 0), array_keys($dates));
            [$previous, $current] = array_chunk($values, $days);
            $metrics[$key] = [
                'label' => $label, 'total' => array_sum($current), 'previous' => array_sum($previous),
                'points' => array_map(null, $current, $previous),
            ];
        }

        return compact('start', 'end', 'metrics') + ['dates' => array_values($dates)];
    }
}
