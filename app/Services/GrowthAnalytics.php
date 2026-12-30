<?php

namespace App\Services;

use App\Enums\Workplace;
use App\Models\ExternalJob;
use App\Models\JobListing;
use App\Models\State;
use App\Support\RegionalJobs;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class GrowthAnalytics
{
    private readonly CarbonImmutable $start;

    private readonly CarbonImmutable $end;

    private readonly CarbonImmutable $prior;

    public function __construct(private readonly int $days, ?CarbonImmutable $start = null)
    {
        $this->end = $start ? $start->addDays($days - 1)->endOfDay() : CarbonImmutable::now('UTC');
        $this->start = $start ?? $this->end->startOfDay()->subDays($days - 1);
        $this->prior = $this->start->subDays($days);
    }

    public function report(bool $finance): array
    {
        return [
            'days' => $this->days, 'start' => $this->start, 'end' => $this->end,
            'regions' => $this->regions(),
        ] + $this->acquisition($finance) + $this->listings();
    }

    private function acquisition(bool $finance): array
    {
        $campaigns = new CampaignAnalytics;
        $groups = $campaigns->groups($this->prior, $this->start, $this->end, daily: $finance);
        $current = $groups->where('recent', 1);
        $previous = $groups->where('recent', 0);
        $referrals = $this->referrals();

        $report = [
            'sources' => $campaigns->sources($current),
            'previousSources' => $campaigns->sources($previous),
            'current' => $campaigns->summary($current) + $referrals[1],
            'previous' => $campaigns->summary($previous) + $referrals[0],
        ];
        if ($finance) {
            $costs = $this->costs($groups);
            $report['campaignCosts'] = $costs[1]['rows'];
            foreach (['previous', 'current'] as $period => $key) {
                $report[$key] += $costs[$period]['totals'];
            }
        }

        return $report;
    }

    // Count each event on its own date. A credit can be spent weeks after registration.
    private function referrals(): array
    {
        $totals = array_fill(0, 2, ['referredCandidates' => 0, 'referredEmployers' => 0, 'earned' => 0, 'redeemed' => 0]);
        $registrations = DB::table('referrals as r')->join('referral_links as l', 'l.id', '=', 'r.referral_link_id')
            ->whereBetween('r.created_at', [$this->prior, $this->end])
            ->where(fn ($q) => $q->where('r.status', '!=', 'blocked')->orWhere('r.qualified_at', '>', $this->end))
            ->selectRaw('case when r.created_at >= ? then 1 else 0 end as recent, l.role, count(*) as amount', [$this->start])
            ->groupBy('recent', 'l.role')->get();
        foreach ($registrations as $row) {
            $totals[$row->recent][$row->role === 'employer' ? 'referredEmployers' : 'referredCandidates'] = (int) $row->amount;
        }
        foreach ([
            'earned' => [DB::table('referrals')->where('status', 'rewarded'), 'qualified_at'],
            'redeemed' => [DB::table('job_orders')->whereNotNull('referral_id'), 'created_at'],
        ] as $metric => [$query, $date]) {
            $rows = $query->whereBetween($date, [$this->prior, $this->end])
                ->selectRaw("case when $date >= ? then 1 else 0 end as recent, count(*) as amount", [$this->start])
                ->groupBy('recent')->get();
            foreach ($rows as $row) {
                $totals[$row->recent][$metric] = (int) $row->amount;
            }
        }

        return $totals;
    }

    // Spend is a campaign-day total, never a per-link charge. Include spend even with no traffic.
    private function costs(Collection $groups): array
    {
        $spend = DB::table('campaign_spend as s')->join('marketing_campaigns as c', 'c.id', '=', 's.marketing_campaign_id')
            ->whereBetween('day', [$this->prior->toDateString(), $this->end->toDateString()])
            ->get(['c.id', 'c.name', 's.day', 's.amount_cents']);
        $traffic = $groups->whereNotNull('marketing_campaign_id')->groupBy(fn ($row) => $row->marketing_campaign_id.'|'.$row->visit_day);
        $costs = [[], []];
        foreach ($spend as $entry) {
            $period = (int) ($entry->day >= $this->start->toDateString());
            $visits = $traffic->get($entry->id.'|'.$entry->day, collect());
            $costs[$period][$entry->id] ??= [
                'name' => $entry->name, 'spend' => 0, 'days' => 0, 'coveredEmployers' => 0, 'coveredPosts' => 0,
            ];
            $row = &$costs[$period][$entry->id];
            $row['days']++;
            $row['spend'] += $entry->amount_cents;
            $row['coveredEmployers'] += $visits->sum('employers');
            $row['coveredPosts'] += $visits->sum('posts');
            unset($row);
        }

        $rates = static fn (array $row) => $row + [
            'signupCost' => $row['coveredEmployers'] ? round($row['spend'] / $row['coveredEmployers']) : null,
            'postCost' => $row['coveredPosts'] ? round($row['spend'] / $row['coveredPosts']) : null,
        ];

        return array_map(function ($items) use ($rates) {
            $rows = collect($items)->map($rates)->sortByDesc('spend');
            $totals = $rates([
                'spend' => $rows->isEmpty() ? null : $rows->sum('spend'),
                'coveredEmployers' => $rows->sum('coveredEmployers'), 'coveredPosts' => $rows->sum('coveredPosts'),
            ]);

            return compact('rows', 'totals');
        }, $costs);
    }

    private function listings(): array
    {
        $counts = [];
        foreach ([
            'direct' => [JobListing::withTrashed()->withoutSamples(), 'first_published_at'],
            'imported' => [ExternalJob::withoutSamples(), 'created_at'],
        ] as $source => [$query, $column]) {
            $counts[$source] = $query->whereBetween($column, [$this->prior, $this->end])
                ->selectRaw("date($column) as day, count(*) as amount")->groupByRaw("date($column)")
                ->toBase()->pluck('amount', 'day');
        }
        $dates = $points = [];
        for ($day = $this->prior; $day <= $this->end; $day = $day->addDay()) {
            $dates[] = $day->format('M j');
            $points[] = [(int) $counts['direct']->get($day->toDateString()), (int) $counts['imported']->get($day->toDateString())];
        }
        [$before, $points] = array_chunk($points, $this->days);
        $direct = array_sum(array_column($points, 0));
        $imported = array_sum(array_column($points, 1));
        $previousDirect = array_sum(array_column($before, 0));
        $previousImported = array_sum(array_column($before, 1));
        $share = static fn ($count, $imports) => $count + $imports ? 100 * $count / ($count + $imports) : null;
        $listings = ['label' => 'New listings', 'total' => $direct + $imported,
            'previousDirect' => $previousDirect, 'previousImported' => $previousImported,
            'share' => $share($direct, $imported), 'previousShare' => $share($previousDirect, $previousImported),
        ] + compact('direct', 'imported', 'points');

        return compact('dates', 'listings');
    }

    private function regions(): Collection
    {
        $demand = DB::table('search_daily_totals')->where('state_code', '!=', '')
            ->whereBetween('day', [$this->start->toDateString(), $this->end->toDateString()])
            ->selectRaw('state_code, sum(searches) as volume, sum(no_results + limited) as limited_count')
            ->groupBy('state_code')->havingRaw('sum(searches) >= ?', [SearchIntelligence::MIN_MARKET])
            ->orderByDesc('limited_count')->orderByDesc('volume')->orderBy('state_code')->get();
        if ($demand->isEmpty()) {
            return collect();
        }

        $states = State::pluck('name', 'code');
        $supply = fn ($query) => $query->whereIn('state_code', $demand->pluck('state_code'))
            ->selectRaw('state_code, count(*) as openings')->groupBy('state_code')->toBase()->pluck('openings', 'state_code');
        $direct = $supply(RegionalJobs::listings());
        $imports = $supply(ExternalJob::visible()->withoutSamples()->where('workplace', '!=', Workplace::Remote));

        return $demand->filter(fn ($row) => isset($states[$row->state_code]))->take(10)->each(function ($row) use ($direct, $imports, $states) {
            $row->name = $states[$row->state_code];
            $row->direct = (int) $direct->get($row->state_code);
            $row->imported = (int) $imports->get($row->state_code);
            $row->url = $row->direct ? route('jobs.place', Str::slug($row->name)) : null;
        });
    }

    public function digest(bool $finance): array
    {
        $report = $this->acquisition($finance);
        $listings = $this->listings()['listings'];
        foreach (['current' => 'direct', 'previous' => 'previousDirect'] as $key => $column) {
            $report[$key]['newDirect'] = $listings[$column];
        }

        $metrics = [
            'visits' => 'Tracked visits', 'rate' => 'Visit to signup', 'employers' => 'Attributed employers',
            'posts' => 'Employers posting', 'newDirect' => 'First publications',
            'referredCandidates' => 'Referred candidates', 'referredEmployers' => 'Referred employers',
            'earned' => 'Credits earned', 'redeemed' => 'Credits redeemed',
        ];
        if ($finance) {
            $metrics += ['spend' => 'Campaign spend', 'signupCost' => 'Cost per employer signup'];
        }
        $rows = [];
        foreach ($metrics as $key => $label) {
            $currency = in_array($key, ['spend', 'signupCost'], true);
            $format = fn ($value, $change = false) => match (true) {
                $value === null => '—',
                $currency => '$'.number_format($value / 100, 2),
                $key === 'rate' => number_format($value, 1).($change ? ' pp' : '%'),
                default => number_format($value),
            };
            $value = $report['current'][$key];
            $prior = $report['previous'][$key];
            $delta = $value === null || $prior === null ? null : round($value - $prior, 1);
            $rows[$key] = [
                'label' => $label, 'value' => $format($value), 'prior' => $format($prior),
                'change' => $delta === null ? '—' : ($delta < 0 ? '−' : ($delta > 0 ? '+' : '')).$format(abs($delta), true),
                'direction' => $key === 'spend' ? 0 : ($delta ?? 0) * ($key === 'signupCost' ? -1 : 1),
            ];
        }

        return $rows;
    }
}
