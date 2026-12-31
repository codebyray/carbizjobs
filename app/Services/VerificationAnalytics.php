<?php

namespace App\Services;

use App\Models\CandidateCertification;
use App\Models\CandidateProfile;
use App\Models\CertificationReview;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class VerificationAnalytics
{
    public function __construct(private readonly int $days) {}

    public function report(): array
    {
        $end = CarbonImmutable::now('UTC');
        $start = $end->startOfDay()->subDays($this->days - 1);
        $tracking = CarbonImmutable::parse(DB::table('platform_signals')
            ->where('name', 'verification:tracking')->value('first_seen_at'), 'UTC');

        $current = $this->period($start, $end, $tracking);
        $previous = $this->period($start->subDays($this->days), $start->subSecond(), $tracking);
        $chart = new PlatformAnalytics($this->days, $start);
        $dates = $chart->dates();
        $series = $chart->compare(array_keys($dates), [
            'requests' => ['Requests', 'inbox', $current['submitted'] + $previous['submitted']],
            'decisions' => ['Decisions', 'clipboard-document-check', $current['completed'] + $previous['completed']],
        ]);

        return compact('current', 'previous', 'start', 'end', 'tracking', 'series') + [
            'days' => $this->days, 'dates' => array_values($dates), 'snapshot' => $this->snapshot($end),
        ];
    }

    private function period(CarbonImmutable $from, CarbonImmutable $to, CarbonImmutable $tracking): array
    {
        // Requests and decisions have independent clocks. A review completed today
        // may have entered the queue before either comparison window.
        $requests = DB::table('certification_reviews')->whereBetween('consented_at', [$from, $to]);
        $candidates = (clone $requests)->join('candidate_certifications as c', 'c.id', '=', 'candidate_certification_id')
            ->distinct()->count('c.user_id');
        $intake = $requests->selectRaw('date(consented_at) as day, request_type, count(*) as total')
            ->groupByRaw('date(consented_at), request_type')->get();

        $seconds = DB::getDriverName() === 'sqlite'
            ? 'round((julianday(reviewed_at) - julianday(consented_at)) * 86400)'
            : 'timestampdiff(second, consented_at, reviewed_at)';
        $decisions = DB::table('certification_reviews')->whereBetween('reviewed_at', [$from, $to])
            ->whereIn('status', array_keys(CertificationReview::DECISIONS))->whereColumn('reviewed_at', '>=', 'consented_at')
            ->selectRaw("date(reviewed_at) as day, request_type, status, count(*) as total, sum($seconds) as elapsed")
            ->groupByRaw('date(reviewed_at), request_type, status')->get();

        $submitted = $intake->groupBy('day')->map->sum('total')->all();
        $completed = $decisions->groupBy('day')->map->sum('total')->all();
        $decisionCount = array_sum($completed);
        $average = $decisionCount ? (int) round($decisions->sum('elapsed') / $decisionCount) : null;
        $outcomes = $decisions->groupBy('status')->map->sum('total')->all() + array_fill_keys(array_keys(CertificationReview::DECISIONS), 0);
        $final = $outcomes['approved'] + $outcomes['declined'];
        $types = [];
        foreach (CertificationReview::TYPES as $type => $label) {
            $rows = $decisions->where('request_type', $type);
            $count = $rows->sum('total');
            $types[$type] = [
                'label' => $label, 'requests' => $intake->where('request_type', $type)->sum('total'),
                'decisions' => $count, 'seconds' => $count ? (int) round($rows->sum('elapsed') / $count) : null,
            ];
        }

        $employers = $tracking > $to ? null : DB::table('verification_activity_days')
            ->whereBetween('active_on', [$from->toDateString(), $to->toDateString()])
            ->selectRaw('action, count(distinct user_id) as total')->groupBy('action')->pluck('total', 'action')->all()
                + array_fill_keys(array_keys(VerificationEngagement::ACTIONS), 0);

        return compact('candidates', 'submitted', 'completed', 'outcomes', 'final', 'types', 'employers') + [
            'requests' => array_sum($submitted), 'decisions' => $decisionCount,
            'seconds' => $average,
        ];
    }

    private function snapshot(CarbonImmutable $now): array
    {
        $active = fn ($user) => $user->activePortalMember('candidate', 'candidate.dashboard.view', 'profile.own.view');
        $queue = CertificationReview::query()->awaitingReview()->whereHas('certification.user', $active)
            ->selectRaw('count(*) as pending, min(consented_at) as oldest')->toBase()->first();
        $eligible = CandidateCertification::query()->current()->where('kind', 'ase')->whereNotNull('path')
            ->whereHas('user', $active)->distinct();

        return [
            'pending' => $queue->pending,
            'age' => $queue->oldest ? (int) CarbonImmutable::parse($queue->oldest, 'UTC')->diffInSeconds($now) : null,
            'eligible' => (clone $eligible)->count('user_id'),
            'participating' => (clone $eligible)->whereHas('latestReview', fn ($q) => $q->whereNull('superseded_at')
                ->whereIn('status', ['pending', ...array_keys(CertificationReview::DECISIONS)]))->count('user_id'),
            'sharing' => CandidateProfile::query()->shared()->withReviewedCredential(true)->count(),
        ];
    }
}
