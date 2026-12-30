<?php

namespace App\Services;

use App\Enums\ListingStatus;
use App\Enums\PromotionType;
use App\Models\JobListing;
use App\Models\ProviderMonth;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class RevenueAnalytics
{
    private const EMPTY_TOTALS = ['orders' => 0, 'gross' => 0, 'refunds' => 0, 'net' => 0];

    private readonly CarbonImmutable $now;

    private readonly CarbonImmutable $start;

    public function __construct(private readonly int $days, ?CarbonImmutable $start = null)
    {
        $this->now = $start ? $start->addDays($days)->subSecond() : CarbonImmutable::now('UTC');
        $this->start = $this->now->startOfDay()->subDays($days - 1);
    }

    public function report(bool $includePartners = false): array
    {
        $monthStart = $this->now->startOfMonth()->subMonths(11);
        $months = [];
        for ($date = $monthStart; $date <= $this->now; $date = $date->addMonth()) {
            $months[$date->format('Y-m')] = ['label' => $date->format('M Y'), 'partner' => null] + self::EMPTY_TOTALS;
        }

        // Statements cover whole months. Never prorate them into rolling upgrade totals.
        if ($includePartners) {
            $statements = ProviderMonth::whereBetween('month', [$monthStart->toDateString(), $this->now->toDateString()])
                ->whereNotNull('revenue_cents')->groupBy('month')->selectRaw('month, sum(revenue_cents) as amount');
            foreach ($statements->pluck('amount', 'month') as $month => $amount) {
                $months[substr($month, 0, 7)]['partner'] = (int) $amount;
            }
        }

        $current = $previous = self::EMPTY_TOTALS;
        $types = [];
        foreach (PromotionType::cases() as $type) {
            $types[$type->value] = ['label' => $type->label()] + self::EMPTY_TOTALS;
        }

        $daily = $this->daily($monthStart);
        $start = $this->start->toDateString();
        $prior = $this->start->subDays($this->days)->toDateString();
        foreach ($daily as $row) {
            $this->add($months[substr($row->day, 0, 7)], $row);
            if ($row->day >= $start) {
                $this->add($current, $row);
                $this->add($types[$row->type], $row);
            } elseif ($row->day >= $prior) {
                $this->add($previous, $row);
            }
        }

        return [
            'days' => $this->days, 'start' => $this->start, 'end' => $this->now,
            'current' => $current, 'previous' => $previous, 'types' => $types,
            'months' => array_values($months),
            'conversion' => $this->conversion(),
            'buyers' => $this->buyers(),
        ];
    }

    public function totals(): array
    {
        $current = $previous = self::EMPTY_TOTALS;
        $start = $this->start->toDateString();
        foreach ($this->daily($this->start->subDays($this->days)) as $row) {
            if ($row->day >= $start) {
                $this->add($current, $row);
            } else {
                $this->add($previous, $row);
            }
        }

        return compact('current', 'previous');
    }

    private function daily(CarbonImmutable $from): iterable
    {
        // Restate cumulative refunds against the original sale, as on the revenue dashboard.
        return $this->payments()->where('paid_at', '>=', $from)
            ->selectRaw('date(paid_at) as day, type, count(*) as orders, sum(amount_cents) as gross,
                sum(case when refunded_at is not null or refunded_cents >= amount_cents
                    then amount_cents else refunded_cents end) as refunds')
            ->groupByRaw('date(paid_at), type')->get();
    }

    private function add(array &$totals, object $row): void
    {
        $totals['orders'] += (int) $row->orders;
        $totals['gross'] += (int) $row->gross;
        $totals['refunds'] += (int) $row->refunds;
        $totals['net'] = $totals['gross'] - $totals['refunds'];
    }

    private function payments(): Builder
    {
        // Keep settled payments after account or listing removal. Seeded placements have no reference.
        return DB::table('job_orders')->whereNotNull('reference')->where('currency', 'USD')
            ->where('amount_cents', '>', 0)->where('paid_at', '<=', $this->now)
            ->where(fn ($q) => $q->whereNull('job_listing_id')
                ->orWhereIn('job_listing_id', JobListing::withTrashed()->withoutSamples()->select('id')->toBase()));
    }

    private function purchases(): Builder
    {
        return $this->payments()->whereNull('review_reason')->whereNull('refunded_at')
            ->whereColumn('refunded_cents', '<', 'amount_cents');
    }

    private function conversion(): object
    {
        // Count a listing once even if it was renewed or received multiple upgrades.
        $range = [$this->start, $this->now];
        $paid = $this->purchases()->where('paid_at', '>=', $this->start)
            ->where(fn ($q) => $q->whereNull('listing_published_at')->orWhere('listing_published_at', '>=', $this->start))
            ->select('job_listing_id')->distinct();

        return JobListing::withTrashed()->withoutSamples()
            ->where(fn ($q) => $q->whereBetween('published_at', $range)
                ->orWhereHas('reviews', fn ($query) => $query->where('status', ListingStatus::Published)
                    ->whereBetween('created_at', $range)))
            ->leftJoinSub($paid, 'paid', 'paid.job_listing_id', '=', 'job_listings.id')
            ->selectRaw('count(*) as listings, count(paid.job_listing_id) as upgraded,
                count(distinct employer_id) as companies,
                count(distinct case when paid.job_listing_id is not null then employer_id end) as paying')->toBase()->first();
    }

    private function buyers(): array
    {
        // Group by company, including earlier purchases when deciding whether the first sale this period is a repeat.
        $companies = $this->purchases()->join('job_listings as jobs', 'jobs.id', '=', 'job_orders.job_listing_id')
            ->selectRaw('jobs.employer_id, min(paid_at) as first_paid,
                count(case when paid_at >= ? then 1 end) as purchases,
                sum(case when paid_at >= ? then amount_cents - refunded_cents else 0 end) as net',
                [$this->start, $this->start])
            ->groupBy('jobs.employer_id')->havingRaw('max(paid_at) >= ?', [$this->start]);

        $results = DB::query()->fromSub($companies, 'sales');
        $counts = (clone $results)->selectRaw('count(*) as companies, sum(purchases) as purchases,
            count(case when first_paid < ? then 1 end) as existing_buyers', [$this->start])->first();

        $top = $results->join('employers', 'employers.id', '=', 'sales.employer_id')
            ->select('employers.name', 'sales.purchases', 'sales.net')
            ->orderByDesc('sales.net')->orderBy('sales.employer_id')->limit(5)->get();

        foreach ($top as $buyer) {
            $buyer->net = (int) $buyer->net;
        }

        return [
            'companies' => (int) $counts->companies,
            'purchases' => (int) $counts->purchases,
            'repeats' => (int) $counts->purchases - ($counts->companies - $counts->existing_buyers),
            'top' => $top,
        ];
    }
}
