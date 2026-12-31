<?php

namespace App\Services;

use App\Enums\EmployerStatus;
use App\Models\JobListing;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class ResponsivenessAnalytics
{
    private const EMPTY_PERIOD = [
        'received' => 0, 'withdrawn' => 0, 'reviewed' => 0, 'reviewSeconds' => 0, 'responses' => [],
    ];

    private const EMPTY_ROW = ['eligible' => 0, 'responded' => 0, 'waiting' => 0, 'week' => 0];

    public function __construct(
        private readonly int $days,
        private readonly ?int $owner,
        private readonly ?int $company,
        private readonly ?int $listing,
    ) {}

    public function report(bool $breakdown): array
    {
        $end = CarbonImmutable::now('UTC');
        $start = $end->startOfDay()->subDays($this->days - 1);
        $prior = $start->subDays($this->days);
        $asOf = $end->toDateTimeString();
        $firstDay = $prior->toDateString();
        $cutoff = $start->subSecond()->toDateTimeString();
        $chart = new PlatformAnalytics($this->days, $start);
        $dates = $chart->dates();
        $delta = $received = $answered = array_fill_keys(array_keys($dates), 0);
        $periods = ['current' => self::EMPTY_PERIOD, 'previous' => self::EMPTY_PERIOD];
        $groups = [];
        $ages = ['Under 24 hours' => 0, '1–2 days' => 0, '3–6 days' => 0, '7 days or more' => 0];

        // Count outstanding applications at each UTC day end, including carry-in from before both periods.
        foreach ($this->records($prior, $end)->lazyById(500, 'id') as $row) {
            $submitted = $row->created_at;
            $withdrawn = $row->withdrawn_at <= $asOf ? $row->withdrawn_at : null;
            $response = $this->firstResponse($row, $withdrawn ?? $asOf);
            $exit = $response ?? $withdrawn;
            $day = substr($submitted, 0, 10);
            if (isset($received[$day])) {
                $received[$day]++;
            }
            if ($response && isset($answered[substr($response, 0, 10)])) {
                $answered[substr($response, 0, 10)]++;
            }
            $delta[max($day, $firstDay)]++;
            if ($exit) {
                $delta[substr($exit, 0, 10)]--;
            }

            $key = $this->owner && $this->company ? $row->job_listing_id : $row->employer_id;
            $since = CarbonImmutable::parse($submitted, 'UTC')->timestamp;
            if (! $exit) {
                $age = $end->timestamp - $since;
                $bucket = match (true) {
                    $age < 86400 => 'Under 24 hours',
                    $age < 3 * 86400 => '1–2 days',
                    $age < 7 * 86400 => '3–6 days',
                    default => '7 days or more',
                };
                $ages[$bucket]++;
                if ($breakdown) {
                    $groups[$key] ??= self::EMPTY_ROW;
                    $groups[$key]['waiting']++;
                    $groups[$key]['week'] += (int) ($age >= 7 * 86400);
                }
            }

            // Measure each submission cohort at its own cutoff. Later replies cannot rewrite the prior period.
            if (! isset($received[$day])) {
                continue;
            }
            $period = $submitted > $cutoff ? 'current' : 'previous';
            $until = $period === 'current' ? $asOf : $cutoff;
            $this->record($periods[$period], $row, $since, $until, $withdrawn, $response);
            if ($breakdown && $period === 'current' && ($response || ! $withdrawn)) {
                $groups[$key] ??= self::EMPTY_ROW;
                $groups[$key]['eligible']++;
                $groups[$key]['responded'] += (int) ($response !== null);
            }
        }

        $balance = 0;
        $waiting = [];
        foreach ($delta as $day => $change) {
            $waiting[$day] = $balance += $change;
        }
        $series = $chart->compare(array_keys($dates), [
            'waiting' => ['Awaiting first response', 'clock', $waiting],
            'received' => ['Applications received', 'inbox', $received],
            'answered' => ['First responses sent', 'paper-airplane', $answered],
        ]);
        // A backlog is a snapshot, not a sum of daily balances.
        $series['waiting']['total'] = $balance;
        $series['waiting']['previous'] = $waiting[$start->subDay()->toDateString()];
        $series['waiting']['caption'] = 'End of period';
        $series['waiting']['reverse'] = true;

        return compact('start', 'end', 'series', 'ages', 'groups') + [
            'hasActivity' => max($waiting) > 0 || array_sum($received) > 0 || array_sum($answered) > 0,
            'days' => $this->days, 'dates' => array_values($dates),
            'current' => $this->metrics($periods['current']), 'previous' => $this->metrics($periods['previous']),
        ];
    }

    private function firstResponse(object $row, string $until): ?string
    {
        $first = null;
        foreach ([$row->first_message, $row->first_offer, $row->invited_at, $row->rejected_at, $row->hired_at] as $at) {
            if ($at && $at >= $row->created_at && $at <= $until && (! $first || $at < $first)) {
                $first = $at;
            }
        }

        return $first;
    }

    private function record(array &$period, object $row, int $since, string $until, ?string $withdrawn, ?string $response): void
    {
        $period['received']++;
        if (! $response && $withdrawn && $withdrawn <= $until) {
            $period['withdrawn']++;

            return;
        }
        if ($row->reviewed_at >= $row->created_at && $row->reviewed_at <= $until && (! $withdrawn || $row->reviewed_at <= $withdrawn)) {
            $period['reviewed']++;
            $period['reviewSeconds'] += CarbonImmutable::parse($row->reviewed_at, 'UTC')->timestamp - $since;
        }
        if ($response && $response <= $until) {
            $period['responses'][] = CarbonImmutable::parse($response, 'UTC')->timestamp - $since;
        }
    }

    private function metrics(array $period): array
    {
        $responses = $period['responses'];
        $eligible = $period['received'] - $period['withdrawn'];
        $responded = count($responses);
        $average = $period['reviewed'] ? (int) round($period['reviewSeconds'] / $period['reviewed']) : null;
        $median = $responded ? (int) round(collect($responses)->median()) : null;
        unset($period['responses'], $period['reviewSeconds']);

        return $period + compact('eligible', 'responded', 'average', 'median');
    }

    private function records(CarbonImmutable $prior, CarbonImmutable $end): Builder
    {
        // Only timestamps and grouping keys. Never read applicant payloads, answers, notes or offer terms.
        $receipts = DB::table('application_submissions as a')
            ->joinSub(JobListing::forHiring()->select('id', 'employer_id'), 'j', 'j.id', '=', 'a.job_listing_id')
            ->join('employers as e', 'e.id', '=', 'j.employer_id')
            ->whereColumn('e.user_id', 'a.owner_id')
            ->whereNull('e.deleted_at')
            ->when($this->owner, fn ($q, $id) => $q->where('a.owner_id', $id)->where('e.status', EmployerStatus::Active))
            ->when($this->company, fn ($q, $id) => $q->where('e.id', $id))
            ->when($this->listing, fn ($q, $id) => $q->where('j.id', $id))
            ->where('a.created_at', '<=', $end)
            ->select(['a.id', 'a.job_listing_id', 'j.employer_id', 'a.created_at', 'a.reviewed_at',
                'a.invited_at', 'a.rejected_at', 'a.hired_at', 'a.withdrawn_at'])
            ->selectSub(DB::table('application_communications')->selectRaw('min(created_at)')
                ->whereColumn('application_submission_id', 'a.id')->whereColumn('created_at', '>=', 'a.created_at'), 'first_message')
            ->selectSub(DB::table('job_offers')->selectRaw('min(created_at)')
                ->whereColumn('application_submission_id', 'a.id')->whereColumn('owner_id', 'a.owner_id')
                ->whereColumn('candidate_id', 'a.user_id')->whereColumn('job_listing_id', 'a.job_listing_id')
                ->whereColumn('created_at', '>=', 'a.created_at'), 'first_offer');

        $rows = DB::query()->fromSub($receipts, 'receipts');
        foreach (['first_message', 'first_offer', 'invited_at', 'rejected_at', 'hired_at', 'withdrawn_at'] as $column) {
            $rows->where(fn ($q) => $q->whereNull($column)->orWhere($column, '>=', $prior));
        }

        return $rows;
    }
}
