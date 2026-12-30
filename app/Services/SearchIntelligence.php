<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class SearchIntelligence
{
    public const MIN_SEARCHES = 5;

    public const MIN_MARKET = 10;

    private const METRICS = [
        'searches' => ['Searches', 'magnifying-glass'],
        'no_results' => ['No matches', 'magnifying-glass-minus'],
        'limited' => ['1–2 matches', 'bars-2'],
        'many' => ['3+ matches', 'bars-3'],
    ];

    private readonly CarbonImmutable $end;

    private readonly CarbonImmutable $start;

    public function __construct(private readonly int $days, ?CarbonImmutable $start = null)
    {
        $this->start = $start ?? CarbonImmutable::today('UTC')->subDays($days - 1);
        $this->end = $this->start->addDays($days - 1);
    }

    public function period(): array
    {
        $prior = $this->start->subDays($this->days);
        $daily = $this->totals($prior)->addSelect('day')->groupBy('day')->get()->keyBy('day');
        $dates = [];
        $series = [];
        for ($date = $prior; $date <= $this->end; $date = $date->addDay()) {
            $dates[] = $date->format('M j');
            $row = $daily->get($date->toDateString());
            $searches = (int) ($row->volume ?? 0);
            $noResults = (int) ($row->empty_count ?? 0);
            $limited = (int) ($row->few ?? 0);
            $series['searches'][] = $searches;
            $series['no_results'][] = $noResults;
            $series['limited'][] = $limited;
            $series['many'][] = $searches - $noResults - $limited;
        }

        $metrics = [];
        foreach (self::METRICS as $key => [$label, $icon]) {
            [$previous, $current] = array_chunk($series[$key], $this->days);
            $metrics[$key] = [
                'label' => $label, 'icon' => $icon, 'points' => array_map(null, $current, $previous),
                'total' => array_sum($current), 'previous' => array_sum($previous),
            ];
        }

        return [
            'days' => $this->days, 'start' => $this->start, 'end' => $this->end,
            'metrics' => $metrics, 'dates' => $dates,
        ];
    }

    public function report(): array
    {
        return $this->period() + [
            'rankings' => [
                'Categories' => $this->ranking('category'),
                'Departments' => $this->ranking('department'),
                'States' => $this->ranking('state_code'),
                'Cities' => $this->ranking('city'),
            ],
            'markets' => $this->markets(),
            'gaps' => $this->gaps(),
            'minimum' => self::MIN_SEARCHES, 'marketMinimum' => self::MIN_MARKET,
        ];
    }

    private function totals(CarbonImmutable $from): Builder
    {
        return DB::table('search_daily_totals')->whereBetween('day', [$from->toDateString(), $this->end->toDateString()])
            ->selectRaw('sum(searches) as volume, sum(no_results) as empty_count,
                sum(limited) as few, sum(matches) as result_count')
            // MySQL returns exact SUM values as decimal strings.
            ->afterQuery(function (Collection $rows) {
                foreach ($rows as $row) {
                    foreach (['volume', 'empty_count', 'few', 'result_count'] as $field) {
                        $row->$field = (int) $row->$field;
                    }
                }
            });
    }

    private function ranking(string $dimension): Collection
    {
        $columns = $dimension === 'city' ? ['city', 'state_code'] : [$dimension];

        $states = $dimension === 'state_code' ? DB::table('states')->pluck('name', 'code') : [];

        return $this->totals($this->start)->addSelect($columns)->where($dimension, '!=', '')
            ->groupBy(...$columns)->havingRaw('sum(searches) >= ?', [self::MIN_SEARCHES])
            ->orderByDesc('volume')->orderBy($dimension)
            ->when($dimension === 'city', fn ($query) => $query->orderBy('state_code'))
            ->limit(8)->get()->each(function ($row) use ($dimension, $states) {
                $row->label = match ($dimension) {
                    'city' => "$row->city, $row->state_code",
                    'state_code' => $states[$row->state_code] ?? $row->state_code,
                    default => $row->$dimension,
                };
            });
    }

    private function markets(): Collection
    {
        // A city search contributes to its own market. State-only searches form a separate group.
        return $this->totals($this->start)->addSelect(['state_code', 'city'])
            ->where('state_code', '!=', '')->groupBy('state_code', 'city')
            ->havingRaw('sum(searches) >= ? and 2 * sum(no_results + limited) >= sum(searches)', [self::MIN_MARKET])
            ->orderByRaw('sum(no_results + limited) desc')->orderByDesc('empty_count')
            ->orderBy('state_code')->orderBy('city')->limit(5)->get();
    }

    public function gaps(): Collection
    {
        return $this->totals($this->start)->addSelect(['department', 'category', 'state_code', 'city'])
            ->where(fn ($q) => $q->where('department', '!=', '')->orWhere('state_code', '!=', ''))
            ->groupBy('department', 'category', 'state_code', 'city')
            ->havingRaw('sum(no_results) >= ?', [self::MIN_SEARCHES])
            ->orderByDesc('empty_count')->orderBy('volume')->orderBy('category')->orderBy('department')
            ->orderBy('state_code')->orderBy('city')->limit(8)->get();
    }
}
