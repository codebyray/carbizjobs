<?php

namespace App\Services;

use App\Enums\EmployerStatus;
use App\Enums\ListingStatus;
use App\Enums\PromotionType;
use App\Models\JobListing;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final readonly class ListingInsights
{
    private function __construct(
        public string $label,
        public string $evidence,
        public string $advice,
        private ?PromotionType $promotion = null,
    ) {}

    /** @param iterable<JobListing> $jobs Already authorized employer listings. */
    public static function forJobs(iterable $jobs, ?CarbonImmutable $until = null): array
    {
        $end = $until ?? now()->toImmutable();
        $start = $end->subDays(7);
        $prior = $start->subDays(7);
        $eligible = collect($jobs)->filter(fn (JobListing $job) => $job->effectiveStatus() === ListingStatus::Published
            && $job->published_at?->lte($start) && $job->employer->status === EmployerStatus::Active)->keyBy('id');
        if ($eligible->isEmpty()) {
            return [];
        }

        $activity = DB::table('listing_events')->whereIn('job_listing_id', $eligible->keys())
            ->where('created_at', '>=', $prior)->where('created_at', $until ? '<' : '<=', $end)
            ->groupBy('job_listing_id')
            ->select('job_listing_id')->selectRaw("
                count(case when event = 'impression' and created_at < ? then 1 end) as previous,
                count(case when event = 'impression' and created_at >= ? then 1 end) as impressions,
                count(distinct case when event = 'view' and created_at >= ? then visitor_id end) as viewers,
                count(case when event = 'click' and created_at >= ? then 1 end) as clicks
            ", [$start, $start, $start, $start])->get();

        $insights = [];
        foreach ($activity as $row) {
            $job = $eligible->get($row->job_listing_id);
            $insight = self::assess($row, $job->acceptsOnSite(), $job->published_at->lte($prior), $until ? 'in the reporting week' : 'in the last 7 days');
            if ($insight) {
                $insights[$job->id] = $insight;
            }
        }

        return $insights;
    }

    private static function assess(object $row, bool $onSite, bool $twoWeeks, string $period): ?self
    {
        if (! $onSite && $row->viewers >= 15 && ! $row->clicks) {
            return new self('No outbound clicks',
                "$row->viewers unique viewers and no link clicks $period.",
                'Test the destination in your preview. Make sure the pay, schedule and next steps are clear before promoting this job.');
        }
        if ($row->impressions >= 50 && $row->viewers < $row->impressions * 0.05 && ! $row->clicks) {
            return new self('Few listing views',
                "$row->impressions impressions and $row->viewers unique viewers $period.",
                'Check that the title names the role and the category matches it. A pay range also helps candidates decide whether to open the job.',
                PromotionType::Highlighted);
        }
        if ($twoWeeks && $row->previous >= 40 && $row->impressions <= $row->previous / 2) {
            return new self('Visibility down',
                "Impressions fell from $row->previous in the previous 7 days to $row->impressions $period.",
                'Check the location and work arrangement, then share the listing through your recruiting channels.',
                $row->clicks >= 5 ? PromotionType::Featured : PromotionType::Bump);
        }

        return null;
    }

    // The listing page already checks permission, checkout status, pricing, eligibility and time remaining.
    public function upgrade(array $offers): ?PromotionType
    {
        foreach ($offers as [$type, $reason]) {
            if ($this->promotion === $type && $reason === null) {
                return $type;
            }
        }

        return null;
    }
}
