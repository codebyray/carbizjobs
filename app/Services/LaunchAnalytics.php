<?php

namespace App\Services;

use App\Models\JobListing;
use App\Models\User;
use App\Support\CandidateOnboarding;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class LaunchAnalytics
{
    private readonly CarbonImmutable $now;

    private readonly CarbonImmutable $start;

    private readonly CarbonImmutable $tracking;

    public function __construct(private readonly int $days, ?CarbonImmutable $start = null)
    {
        $this->now = CarbonImmutable::now('UTC');
        $this->start = $start ?? $this->now->startOfDay()->subDays($days - 1);
        $this->tracking = CarbonImmutable::parse(
            DB::table('platform_signals')->where('name', 'launch:tracking')->value('first_seen_at'), 'UTC'
        );
    }

    public function report(): array
    {
        return [
            'days' => $this->days, 'start' => $this->start, 'end' => $this->start->addDays($this->days - 1),
            'tracking' => $this->tracking,
            'current' => $this->period($this->start),
            'previous' => $this->period($this->start->subDays($this->days)),
        ];
    }

    private function period(CarbonImmutable $from): array
    {
        $to = $from->addDays($this->days)->subSecond()->min($this->now);
        $invites = DB::table('early_access_invitations')->whereBetween('invited_at', [$from, $to])
            ->where(fn ($q) => $q->whereNull('email')->orWhere('email', 'not like', '%@carbizjobs.invalid'))
            ->selectRaw('count(email) as issued,
                count(case when email is not null and uses > 0 then 1 end) as accepted,
                sum(case when email is null then max_uses else 0 end) as seats,
                sum(case when email is null then uses else 0 end) as redeemed')->first();
        $visits = DB::table('conversion_visits')->whereBetween('created_at', [$from, $to])
            ->selectRaw('count(signup_opened_at) as opens,
                count(case when signup_completed_at >= signup_opened_at and signup_completed_at <= ? then 1 end) as completions', [$to])->first();

        $result = array_map('intval', (array) $invites + (array) $visits);
        foreach (['candidate', 'employer'] as $role) {
            $result[$role] = $this->onboarding($role, $from, $to) + $this->activity($role, $from, $to);
        }

        return $result;
    }

    private function accounts(string $role): Builder
    {
        return User::role($role)->where('users.email', 'not like', '%@carbizjobs.invalid')
            ->whereDoesntHave('roles', fn ($q) => $q->where('name', 'admin'))->toBase();
    }

    // Use one row per signup, even for multiple businesses, jobs or applications.
    // Like Conversions, measure both signup cohorts' progress as of the report run.
    private function onboarding(string $role, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $accounts = $this->accounts($role)->whereBetween('users.created_at', [$from, $to]);
        $milestones = (clone $accounts)->select('users.id', 'users.created_at', 'users.email_verified_at')
            ->groupBy('users.id', 'users.created_at', 'users.email_verified_at');

        if ($role === 'employer') {
            $jobs = JobListing::withTrashed()->withoutSamples()->whereBetween('first_published_at', [$from, $this->now])
                ->select('employer_id', 'first_published_at');
            $milestones->leftJoin('employers', 'employers.user_id', '=', 'users.id')
                ->leftJoinSub($jobs, 'jobs', fn ($join) => $join->on('jobs.employer_id', '=', 'employers.id')
                    ->on('jobs.first_published_at', '>=', 'users.created_at'))
                ->selectRaw('min(jobs.first_published_at) as milestone');
        } else {
            $milestones->leftJoin('application_submissions as submissions', fn ($join) => $join
                ->on('submissions.user_id', '=', 'users.id')->on('submissions.created_at', '>=', 'users.created_at')
                ->where('submissions.created_at', '<=', $this->now))
                ->selectRaw('min(submissions.created_at) as milestone');
        }

        $elapsed = DB::getDriverName() === 'sqlite'
            ? '(julianday(milestone) - julianday(created_at)) * 86400'
            : 'timestampdiff(second, created_at, milestone)';
        $stats = DB::query()->fromSub($milestones, 'signups')
            ->selectRaw("count(*) as registrations, count(case when email_verified_at <= ? then 1 end) as verified,
                count(milestone) as reached, avg($elapsed) as seconds", [$this->now])->first();
        $complete = (int) $stats->reached;
        if ($role === 'candidate') {
            $accounts->join('candidate_profiles as profile', 'profile.user_id', '=', 'users.id');
            foreach (CandidateOnboarding::REQUIRED_GROUPS as $fields) {
                $accounts->where(function ($query) use ($fields) {
                    foreach ($fields as $field) {
                        $query->orWhereRaw("trim(profile.$field) <> ''");
                    }
                });
            }
            $complete = $accounts->count();
        }

        return [
            'registrations' => (int) $stats->registrations, 'verified' => (int) $stats->verified,
            'onboarded' => $complete, 'reached' => (int) $stats->reached,
            'seconds' => $stats->seconds === null ? null : (int) round($stats->seconds),
        ];
    }

    private function activity(string $role, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $result = ['active' => null, 'repeat' => null, 'days' => null];
        if ($to >= $this->tracking) {
            $days = $this->accounts($role)->join('launch_activity_days as visits', 'visits.user_id', '=', 'users.id')
                ->whereBetween('visits.active_on', [$from->toDateString(), $to->toDateString()])
                ->groupBy('users.id')->selectRaw('users.id, count(*) as visits');
            $totals = DB::query()->fromSub($days, 'activity')
                ->selectRaw('count(*) as active, count(case when visits > 1 then 1 end) as returning_count, sum(visits) as days_count')->first();
            $result = ['active' => (int) $totals->active, 'repeat' => (int) $totals->returning_count, 'days' => (int) $totals->days_count];
        }

        // Measure returns due during the period. A partial rollout day or today
        // must never count as a missed return.
        $first = $from->max($this->tracking->ceilDay());
        $last = $to->min($this->now->startOfDay()->subSecond());
        foreach ([7, 30] as $day) {
            $eligible = $returned = 0;
            if ($first <= $last) {
                $due = DB::getDriverName() === 'sqlite'
                    ? "date(users.created_at, '+$day days')"
                    : "date_add(date(users.created_at), interval $day day)";
                $retention = $this->accounts($role)
                    ->whereBetween('users.created_at', [$first->subDays($day), $last->subDays($day)])
                    ->leftJoin('launch_activity_days as visits', fn ($join) => $join
                        ->on('visits.user_id', '=', 'users.id')->whereRaw("visits.active_on = $due"))
                    ->selectRaw('count(*) as eligible, count(visits.user_id) as returned_count')->first();
                $eligible = (int) $retention->eligible;
                $returned = (int) $retention->returned_count;
            }
            $result['eligible'.$day] = $eligible;
            $result['returned'.$day] = $returned;
        }

        return $result;
    }

    public static function rate(?int $count, ?int $base): ?float
    {
        return $base ? round(100 * $count / $base, 1) : null;
    }

    public static function duration(?int $seconds): string
    {
        return match (true) {
            $seconds === null => '—',
            $seconds < 60 => '<1 min',
            $seconds < 3600 => round($seconds / 60).' min',
            $seconds < 86400 => round($seconds / 3600, 1).' hr',
            default => number_format($seconds / 86400, 1).' days',
        };
    }

    public function digest(): array
    {
        $report = $this->report();
        $metrics = [
            ['Email invitations accepted', 'rate', fn ($d) => self::rate($d['accepted'], $d['issued'])],
            ['Registration completion', 'rate', fn ($d) => self::rate($d['completions'], $d['opens'])],
            ['Candidate setup', 'rate', fn ($d) => self::rate($d['candidate']['onboarded'], $d['candidate']['registrations'])],
            ['Employer setup', 'rate', fn ($d) => self::rate($d['employer']['onboarded'], $d['employer']['registrations'])],
            ['Active candidates', 'count', fn ($d) => $d['candidate']['active']],
            ['Active employers', 'count', fn ($d) => $d['employer']['active']],
            ['Day 7 return rate', 'rate', fn ($d) => self::rate(
                $d['candidate']['returned7'] + $d['employer']['returned7'],
                $d['candidate']['eligible7'] + $d['employer']['eligible7'],
            )],
            ['Avg. to first job', 'duration', fn ($d) => $d['employer']['seconds']],
            ['Avg. to first Quick Apply', 'duration', fn ($d) => $d['candidate']['seconds']],
        ];

        $rows = [];
        foreach ($metrics as [$label, $type, $measure]) {
            $value = $measure($report['current']);
            $prior = $measure($report['previous']);
            $format = fn ($n) => match (true) {
                $n === null => '—',
                $type === 'duration' => self::duration($n),
                $type === 'rate' => $n.'%',
                default => number_format($n),
            };
            $delta = $value === null || $prior === null ? null : round($value - $prior, 1);
            $change = match (true) {
                $delta === null => '—',
                $delta == 0 => '0',
                $type === 'duration' => self::duration((int) abs($delta)),
                $type === 'rate' => abs($delta).' pp',
                default => number_format(abs($delta)),
            };
            $rows[] = [
                'label' => $label, 'value' => $format($value), 'prior' => $format($prior),
                'change' => ($delta < 0 ? '−' : ($delta > 0 ? '+' : '')).$change,
                'direction' => ($type === 'duration' ? -1 : 1) * ($delta ?? 0),
            ];
        }

        return $rows;
    }
}
