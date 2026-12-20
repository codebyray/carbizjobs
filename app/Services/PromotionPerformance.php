<?php

namespace App\Services;

use App\Enums\ListingStatus;
use App\Enums\PromotionType;
use App\Models\JobOrder;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class PromotionPerformance
{
    /** The controller checks both purchase and listing ownership before requesting a report. */
    public static function report(JobOrder $order): array
    {
        $job = $order->jobListing;
        $promotion = $order->promotion;
        $now = CarbonImmutable::now('UTC')->startOfSecond();
        $start = $promotion->starts_at->toImmutable();
        $published = $order->listing_published_at?->toImmutable();
        $listingEnd = $order->listing_ends_at?->toImmutable();
        $linkType = $order->listing_link_type;

        // Orders created before reporting only have a publication date. Never borrow a later term.
        if ($job->published_at && $published?->eq($job->published_at) && $job->status === ListingStatus::Published) {
            $listingEnd ??= $job->expires_at?->toImmutable();
            $linkType ??= $job->link_type;
        }

        $bump = $order->type === PromotionType::Bump;
        $end = min(array_filter([
            $promotion->ends_at->toImmutable(), $promotion->revoked_at, $order->refunded_at,
            $listingEnd, $bump ? $start->addDay() : null,
        ]))->toImmutable();
        $running = $now < $end;
        $observed = min($now, $end);
        $seconds = max(0, $observed->timestamp - $start->timestamp);
        $baseline = $start->subSeconds($seconds);
        $after = $end->addSeconds($seconds);
        $cutoff = $now->startOfDay()->subDays(179);
        $windows = [
            'before' => self::window($order, $published ? max($baseline, $published) : $start, $start, $cutoff),
            'during' => self::window($order, $start, $observed, $cutoff),
            'after' => self::window($order, $end, $listingEnd ? max($end, min($after, $listingEnd, $now)) : $end, $cutoff),
        ];

        $during = $windows['during']['counts'];
        $before = $windows['before']['counts'];
        $change = null;
        if ($during && $before && ! $before->legacy && ! $during->legacy && $published <= $baseline) {
            $change = [];
            foreach (EmployerAnalytics::METRICS as $key => $_) {
                $change[$key] = $during->$key - $before->$key;
            }
        }

        $net = $order->refunded_at ? 0 : max(0, $order->amount_cents - $order->refunded_cents);
        $costPerClick = $during?->clicks && $net ? $net / $during->clicks : null;

        // A bump and highlight can run together. A neighboring purchase can also affect the baseline.
        $overlap = $job->promotions()->where('job_order_id', '!=', $order->id)
            ->where('starts_at', '<', $windows['after']['counts'] ? $windows['after']['to'] : $observed)
            ->where('ends_at', '>', $windows['before']['from'])
            ->where(fn ($q) => $q->whereNull('revoked_at')->orWhere('revoked_at', '>', $windows['before']['from']))
            ->exists();

        return compact('windows', 'change', 'running', 'bump', 'net', 'costPerClick', 'overlap', 'linkType');
    }

    // Half-open intervals assign an event on a boundary to exactly one period.
    private static function window(JobOrder $order, CarbonImmutable $from, CarbonImmutable $to, CarbonImmutable $cutoff): array
    {
        $counts = null;
        $expired = $from < $cutoff && $from < $to;
        if (! $expired && $from < $to) {
            $events = DB::table('listing_events as e')->where('e.job_listing_id', $order->job_listing_id)
                ->where('e.created_at', '>=', $from)->where('e.created_at', '<', $to);
            $counts = EmployerAnalytics::metrics($events)
                ->selectRaw("count(case when e.source = 'legacy' then 1 end) as legacy")->first();
        }

        return compact('from', 'to', 'counts', 'expired');
    }
}
