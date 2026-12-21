<?php

namespace App\Services;

use App\Enums\EmployerStatus;
use App\Models\ApplicationSubmission;
use App\Models\JobAlert;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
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

    public function __construct(private User $owner, private int $days, private ?int $company, private ?int $listing, private ?CarbonImmutable $week = null)
    {
        $this->end = $week?->addWeek() ?? CarbonImmutable::tomorrow('UTC');
        $this->start = $this->end->subDays($days);
    }

    private function jobs(): HasManyThrough
    {
        $jobs = $this->owner->jobListings();
        if ($this->week) {
            $jobs->withoutSamples()->where('employers.status', EmployerStatus::Active);
        }
        if ($this->company) {
            $jobs->where('job_listings.employer_id', $this->company);
        }
        if ($this->listing) {
            $jobs->where('job_listings.id', $this->listing);
        }

        return $jobs;
    }

    private function events(bool $previous = false): Builder
    {
        $jobs = $this->jobs()->select('job_listings.id')->toBase();

        return DB::table('listing_events as e')->whereIn('e.job_listing_id', $jobs)
            ->where('e.created_at', '>=', $previous ? $this->start->subDays($this->days) : $this->start)
            ->where('e.created_at', '<', $previous ? $this->start : $this->end);
    }

    public function applications(): object
    {
        // A session can apply to several different jobs. Match each to its own first
        // view and form open within this window. IDs preserve order within a second.
        $sessions = $this->events()->whereIn('event', ['apply_view', 'apply_start', 'apply_submit'])
            ->whereNotNull('visitor_id')->groupBy('job_listing_id', 'visitor_id')
            ->selectRaw("
                min(case when event = 'apply_view' then id end) as viewed,
                min(case when event = 'apply_start' then id end) as started,
                max(case when event = 'apply_submit' then id end) as submitted
            ");

        $stats = DB::query()->fromSub($sessions, 'sessions')->selectRaw('
            count(viewed) as viewers,
            count(started) as starts,
            count(case when submitted > viewed then 1 end) as converted,
            count(case when submitted > started then 1 end) as completed
        ')->first();

        // Count actual receipts independently, including submissions without a tracked start.
        $stats->received = ApplicationSubmission::where('owner_id', $this->owner->id)
            ->whereIn('job_listing_id', $this->jobs()->select('job_listings.id')->toBase())
            ->where('created_at', '>=', $this->start)->where('created_at', '<', $this->end)->count();
        $stats->conversion = self::rate($stats);
        $stats->completion = $stats->starts ? round(100 * $stats->completed / $stats->starts, 1).'%' : '—';

        return $stats;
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

    public function totals(bool $previous = false): object
    {
        return self::metrics($this->events($previous))->first();
    }

    public function newFollowers(): int
    {
        $companies = $this->owner->employers()->where('status', EmployerStatus::Active)
            ->when($this->company, fn ($q, $id) => $q->whereKey($id))->select('id')->toBase();

        return JobAlert::whereIn('employer_id', $companies)
            ->where('created_at', '>=', $this->start)->where('created_at', '<', $this->end)->count();
    }

    public function topJobs(): Collection
    {
        $counts = self::metrics($this->events())->addSelect('e.job_listing_id')->groupBy('e.job_listing_id');

        return $this->jobs()->joinSub($counts, 'stats', 'stats.job_listing_id', '=', 'job_listings.id')
            ->select(['job_listings.id', 'job_listings.title', 'employers.name as company', 'stats.viewers', 'stats.clicks'])
            ->orderByDesc('stats.clicks')->orderByDesc('stats.viewers')->orderByDesc('stats.impressions')
            ->orderBy('job_listings.id')->limit(3)->toBase()->get();
    }

    public function report(): array
    {
        $totals = $this->withConversions(self::metrics($this->events()))->first();
        $previous = $this->totals(true);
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

        return $this->jobs()
            ->leftJoinSub($counts, 'stats', 'stats.job_listing_id', '=', 'job_listings.id')
            ->where(function ($q) {
                $q->whereNotNull('stats.job_listing_id')->orWhere(function ($term) {
                    $term->whereNotNull('job_listings.published_at');
                    if ($this->week) {
                        $term->where('job_listings.published_at', '<', $this->end)
                            ->where('job_listings.expires_at', '>', $this->start);
                    }
                });
            })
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
