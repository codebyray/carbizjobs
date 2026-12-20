<?php

namespace App\Services;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class EmployerAnalytics
{
    public const METRICS = [
        'impressions' => ['Impressions', 'presentation-chart-bar'],
        'viewers' => ['Unique viewers', 'eye'],
        'saves' => ['Saves', 'bookmark'],
        'clicks' => ['Link clicks', 'cursor-arrow-rays'],
    ];

    public readonly CarbonImmutable $start;

    public readonly CarbonImmutable $end;

    public function __construct(private User $owner, private int $days, private ?int $company, private ?int $listing)
    {
        $this->end = CarbonImmutable::tomorrow('UTC');
        $this->start = $this->end->subDays($days);
    }

    private function events(bool $previous = false): Builder
    {
        $jobs = $this->owner->jobListings()
            ->when($this->company, fn ($q, $id) => $q->where('job_listings.employer_id', $id))
            ->when($this->listing, fn ($q, $id) => $q->where('job_listings.id', $id))
            ->select('job_listings.id')->toBase();

        return DB::table('listing_events as e')->whereIn('e.job_listing_id', $jobs)
            ->where('e.created_at', '>=', $previous ? $this->start->subDays($this->days) : $this->start)
            ->where('e.created_at', '<', $previous ? $this->start : $this->end);
    }

    public static function metrics(Builder $events): Builder
    {
        return $events->selectRaw("
            count(case when e.event = 'impression' then 1 end) as impressions,
            count(distinct case when e.event = 'view' then e.visitor_id end) as viewers,
            count(case when e.event = 'save' then 1 end) as saves,
            count(case when e.event = 'click' then 1 end) as clicks
        ");
    }

    // A viewer must click the same job after viewing it, inside the selected period.
    private function withConversions(Builder $query): Builder
    {
        return $query->selectRaw("count(distinct case when e.event = 'view' and exists (
            select 1 from listing_events as c where c.job_listing_id = e.job_listing_id
              and c.event = 'click' and c.visitor_id = e.visitor_id
              and c.created_at >= e.created_at and c.created_at < ?
        ) then e.visitor_id end) as converted", [$this->end]);
    }

    public function report(): array
    {
        $totals = $this->withConversions(self::metrics($this->events()))->first();
        $previous = self::metrics($this->events(true))->first();
        $byDay = self::metrics($this->events())->selectRaw('date(e.created_at) as day')
            ->groupByRaw('date(e.created_at)')->get()->keyBy('day');
        $series = [];
        for ($day = $this->start; $day < $this->end; $day = $day->addDay()) {
            $row = $byDay->get($day->toDateString());
            $point = ['label' => $day->format('M j')];
            foreach (self::METRICS as $key => $metric) {
                $point[$key] = (int) ($row->$key ?? 0);
            }
            $series[] = $point;
        }
        $sources = $this->events()->where('e.event', 'view')->groupBy('e.source')
            ->selectRaw('e.source, count(*) as total')->orderByDesc('total')->orderBy('e.source')->pluck('total', 'source');

        return compact('totals', 'previous', 'series', 'sources');
    }

    public function comparison()
    {
        $counts = $this->withConversions(self::metrics($this->events()))
            ->addSelect('e.job_listing_id')->groupBy('e.job_listing_id');

        return $this->owner->jobListings()->when($this->company, fn ($q, $id) => $q->where('job_listings.employer_id', $id))
            ->leftJoinSub($counts, 'stats', 'stats.job_listing_id', '=', 'job_listings.id')
            ->where(fn ($q) => $q->whereNotNull('job_listings.published_at')->orWhereNotNull('stats.job_listing_id'))
            ->select(['job_listings.id', 'job_listings.title', 'job_listings.employer_id', 'job_listings.city', 'job_listings.state_code',
                'employers.name as company', 'stats.viewers', 'stats.impressions', 'stats.clicks', 'stats.saves', 'stats.converted'])
            ->orderByRaw('coalesce(stats.viewers, 0) desc')->orderByDesc('job_listings.id')
            ->paginate(10)->withQueryString();
    }

    public static function rate(object $row): string
    {
        return $row->viewers ? round(100 * $row->converted / $row->viewers, 1).'%' : '—';
    }
}
