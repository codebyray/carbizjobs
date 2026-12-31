<?php

namespace App\Services;

use App\Models\JobApplication;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class CandidateInsights
{
    private const EVENTS = [
        'sent' => ['Quick Apply submissions', 'paper-airplane', 'submission'],
        'responses' => ['First responses', 'envelope', 'first response'],
        'invites' => ['Interview invitations', 'calendar-days', 'interview invitation'],
        'offers' => ['First offers', 'document-text', 'offer'],
        'hires' => ['Hires', 'briefcase', 'hire'],
        'tracked' => ['Other applications', 'clipboard-document-list', 'other application'],
    ];

    public static function lastWeek(): CarbonImmutable
    {
        return CarbonImmutable::now(JobApplication::TIMEZONE)->startOfWeek(CarbonInterface::MONDAY)->subWeek();
    }

    public static function summary(User $user, CarbonImmutable $week): ?string
    {
        $report = self::report($user, week: $week);
        $parts = [];
        foreach (self::EVENTS as $key => [, , $noun]) {
            $count = $report['series'][$key]['total'];
            if ($count) {
                $parts[] = $count.' '.Str::plural($noun, $count);
            }
        }

        return $parts ? implode(' · ', $parts).'. View your private job search insights for the week.' : null;
    }

    public static function report(User $user, int $days = 30, ?CarbonImmutable $week = null): array
    {
        $now = CarbonImmutable::now(JobApplication::TIMEZONE);
        $days = $week ? 7 : $days;
        $start = $week ?? $now->startOfDay()->subDays($days - 1);
        $end = $week ? $week->addWeek()->subSecond() : $now;
        $prior = $start->subDays($days);
        $since = $start->utc()->toDateTimeString();
        $from = $prior->utc()->toDateTimeString();
        $until = $end->utc()->toDateTimeString();
        $chart = new PlatformAnalytics($days, $start);
        $dates = $chart->dates();
        $events = array_fill_keys(array_keys(self::EVENTS), []);
        $counts = ['sent' => 0, 'responses' => 0, 'invites' => 0, 'offers' => 0, 'hires' => 0, 'withdrawn' => 0];
        $times = [];

        // The activity chart includes replies to older submissions. Rates only use
        // applications submitted during the selected period, measured at its close.
        $receipts = DB::table('application_submissions as a')
            ->where('a.user_id', $user->id)->where('a.created_at', '<=', $until)
            ->select(['a.id', 'a.created_at', 'a.invited_at', 'a.rejected_at', 'a.hired_at', 'a.withdrawn_at']);
        foreach (ApplicationMilestones::withFirstEvents($receipts)->lazyById(500, 'a.id', 'id') as $row) {
            $cutoff = min($until, $row->withdrawn_at ?? $until);
            $response = ApplicationMilestones::firstResponse($row, $cutoff);
            $inPeriod = $row->created_at >= $since;
            if ($inPeriod && $response) {
                $times[] = CarbonImmutable::parse($response, 'UTC')->timestamp - CarbonImmutable::parse($row->created_at, 'UTC')->timestamp;
            } elseif ($inPeriod && $row->withdrawn_at && $row->withdrawn_at <= $until) {
                $counts['withdrawn']++;
            }

            foreach (['sent' => $row->created_at, 'responses' => $response, 'invites' => $row->invited_at,
                'offers' => $row->first_offer, 'hires' => $row->hired_at] as $key => $at) {
                if (! $at || $at < $from || $at < $row->created_at || $at > $cutoff) {
                    continue;
                }
                $day = CarbonImmutable::parse($at, 'UTC')->setTimezone(JobApplication::TIMEZONE)->toDateString();
                $events[$key][$day] = ($events[$key][$day] ?? 0) + 1;
                if ($inPeriod) {
                    $counts[$key]++;
                }
            }
        }

        // A tracker card can mirror a receipt by explicit link or by listing.
        $events['tracked'] = DB::table('job_applications as t')
            ->where('t.user_id', $user->id)->whereNull('t.application_submission_id')
            ->where('t.applied_on', '>=', $prior->toDateString())
            ->where('t.applied_on', '<', $end->addDay()->toDateString())
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('application_submissions as a')
                ->whereColumn('a.user_id', 't.user_id')->whereColumn('a.job_listing_id', 't.job_listing_id'))
            ->selectRaw('date(t.applied_on) as day_key, count(*) as total')
            ->groupBy('day_key')->pluck('total', 'day_key')->all();

        $sources = [];
        foreach (self::EVENTS as $key => [$label, $icon]) {
            $sources[$key] = [$label, $icon, $events[$key]];
        }
        $series = $chart->compare(array_keys($dates), $sources);
        $counts['eligible'] = $counts['sent'] - $counts['withdrawn'];
        $counts['median'] = $times ? (int) round(collect($times)->median()) : null;

        return compact('start', 'end', 'days', 'week', 'counts', 'series') + [
            'dates' => array_values($dates),
            'hasActivity' => array_sum(array_column($series, 'total')) > 0,
        ];
    }
}
