<?php

namespace App\Services;

use App\Enums\EmployerStatus;
use App\Models\Employer;
use App\Models\EmployerVerification;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final readonly class EmployerTrustAnalytics
{
    public function __construct(private int $days) {}

    public function report(): array
    {
        $end = CarbonImmutable::now('UTC');
        $start = $end->startOfDay()->subDays($this->days - 1);
        $prior = $start->subDays($this->days);
        $chart = new PlatformAnalytics($this->days, $start);
        $dates = $chart->dates();
        $series = $chart->compare(array_keys($dates), [
            'jobs' => ['Job reports', 'briefcase', $this->daily(DB::table('job_reports')
                ->whereIn('reason', ['scam', 'impersonation', 'destination', 'payment', 'sensitive']), 'created_at', $prior, $end)],
            'messages' => ['Message reports', 'chat-bubble-left-right', $this->daily(DB::table('message_reports')
                ->whereIn('reason', ['scam', 'impersonation', 'sensitive']), 'created_at', $prior, $end)],
            'fraud' => ['Scam cases', 'flag', $this->daily(DB::table('support_tickets')
                ->where('category', 'fraud'), 'verified_at', $prior, $end)],
            'impersonation' => ['Impersonation cases', 'identification', $this->daily(DB::table('support_tickets')
                ->where('category', 'impersonation'), 'verified_at', $prior, $end)],
        ]);

        return compact('start', 'end', 'series') + [
            'days' => $this->days, 'dates' => array_values($dates),
            'coverage' => $this->coverage(),
            'current' => $this->period([$start, $end]),
            'previous' => $this->period([$prior, $start->subSecond()]),
        ];
    }

    private function daily(Builder $query, string $column, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return $query->whereBetween($column, [$from, $to])->selectRaw("date($column) as day, count(*) as total")
            ->groupBy('day')->pluck('total', 'day')->all();
    }

    private function coverage(): array
    {
        // Use the same ownership, eligibility and expiration rules as the public badge.
        $companies = Employer::where('status', EmployerStatus::Active)
            ->whereHas('user', fn ($user) => $user->activePortalMember('employer', 'employer.dashboard.view'));
        $eligible = (clone $companies)->count();
        $verified = $companies->whereHas('currentVerification')->count();
        $pending = EmployerVerification::eligible()->where('status', 'pending')->count();

        return compact('eligible', 'verified', 'pending') + ['adoption' => LaunchAnalytics::rate($verified, $eligible)];
    }

    private function period(array $window): array
    {
        // Submission cohorts and decisions made during the period have different denominators.
        $cohort = DB::table('employer_verifications')->whereBetween('submitted_at', $window)
            ->selectRaw('count(*) as submitted, count(reviewed_at) as completed, sum(renewal) as renewals')->first();
        $seconds = DB::getDriverName() === 'sqlite'
            ? 'round((julianday(reviewed_at) - julianday(submitted_at)) * 86400)'
            : 'timestampdiff(second, submitted_at, reviewed_at)';
        // Expiration is set only on approval, and survives a later replacement or revocation.
        $reviews = DB::table('employer_verifications')->whereBetween('reviewed_at', $window)
            ->whereColumn('reviewed_at', '>=', 'submitted_at')->groupBy('method')
            ->selectRaw("method, count(*) as decisions, count(expires_at) as approved, sum($seconds) as elapsed")->get();
        $turnaround = fn ($count, $total) => $count ? (int) round($total / $count) : null;
        $methods = [];
        foreach (['manual', 'domain'] as $method) {
            $row = $reviews->firstWhere('method', $method);
            $methods[$method] = [
                'decisions' => $row->decisions ?? 0, 'approved' => $row->approved ?? 0,
                'seconds' => $turnaround($row->decisions ?? 0, $row->elapsed ?? 0),
            ];
        }

        $activity = DB::table('listing_events')->whereBetween('created_at', $window)
            ->whereNotNull('candidate_verified_business')->groupBy('candidate_verified_business', 'event')
            ->selectRaw('candidate_verified_business, event, count(*) as total')->get();
        $engagement = [];
        foreach (['view', 'save', 'apply_start', 'apply_submit', 'click'] as $event) {
            $rows = $activity->where('event', $event);
            $verified = $rows->where('candidate_verified_business', 1)->sum('total');
            $engagement[$event] = [
                'verified' => $verified, 'other' => $rows->sum('total') - $verified,
                'share' => LaunchAnalytics::rate($verified, $rows->sum('total')),
            ];
        }

        return compact('methods', 'engagement') + [
            'submitted' => $cohort->submitted, 'completed' => $cohort->completed, 'renewals' => (int) $cohort->renewals,
            'completion' => LaunchAnalytics::rate($cohort->completed, $cohort->submitted),
            'seconds' => $turnaround($reviews->sum('decisions'), $reviews->sum('elapsed')),
            'violations' => $this->violations($window),
        ];
    }

    private function violations(array $window): array
    {
        // Collapse duplicate reports on the same listing. A resolution alone is not a finding.
        $jobs = DB::table('job_reports as r')->join('job_listings as j', 'j.id', '=', 'r.job_listing_id')
            ->where('r.resolution', 'confirmed')->whereBetween('r.reviewed_at', $window)
            ->select('j.employer_id', 'j.id')->distinct();
        // The contact initiator represents the company. Never attribute the candidate's messages
        // or an impersonation complaint about a possible victim to that business.
        $messages = DB::table('message_reports as r')->join('private_messages as m', 'm.id', '=', 'r.private_message_id')
            ->join('contact_requests as c', 'c.id', '=', 'm.contact_request_id')
            ->whereColumn('r.sender_id', 'c.sender_id')->whereNotNull('c.employer_id')
            ->where('r.resolution', 'confirmed')->whereBetween('r.reviewed_at', $window)
            ->select('c.employer_id', 'm.id');
        $answers = DB::table('message_reports as r')->join('private_messages as m', 'm.id', '=', 'r.private_message_id')
            ->join('employer_questions as q', 'q.id', '=', 'm.employer_question_id')
            ->whereColumn('r.sender_id', 'q.owner_id')
            ->where('r.resolution', 'confirmed')->whereBetween('r.reviewed_at', $window)
            ->select('q.employer_id', 'm.id');
        $companies = DB::query()->fromSub($jobs->unionAll($messages)->unionAll($answers), 'findings')
            ->groupBy('employer_id')->selectRaw('employer_id, count(*) as findings');
        $stats = DB::query()->fromSub($companies, 'companies')
            ->selectRaw('sum(findings) as total, count(*) as companies, sum(case when findings > 1 then 1 else 0 end) as repeats')->first();

        return ['total' => (int) $stats->total, 'companies' => $stats->companies, 'repeats' => (int) $stats->repeats];
    }
}
