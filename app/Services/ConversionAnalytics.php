<?php

namespace App\Services;

use App\Models\Employer;
use App\Models\JobListing;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class ConversionAnalytics
{
    private readonly CarbonImmutable $end;

    public function __construct(private readonly int $days)
    {
        $this->end = CarbonImmutable::now('UTC');
    }

    public function report(): array
    {
        $start = $this->end->startOfDay()->subDays($this->days - 1);

        return [
            'days' => $this->days, 'start' => $start, 'end' => $this->end, 'live' => app()->isProduction(),
            'current' => $this->period($start, $this->end),
            'previous' => $this->period($start->subDays($this->days), $start->subSecond()),
        ];
    }

    // Both groups are evaluated as of now. Keep registration, owner, company
    // and renewal denominators separate, even when an owner has many companies.
    private function period(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $range = [$from, $to];
        $visits = DB::table('conversion_visits')->whereBetween('created_at', $range)
            ->selectRaw('count(pricing_at) as views, count(guest_at) as guests,
                count(annual_at) as annual, count(compare_at) as comparisons,
                count(free_at) as free_clicks, count(paid_at) as paid_clicks,
                count(case when free_at is not null or paid_at is not null then 1 end) as clicks,
                count(case when registered_at >= guest_at then 1 end) as pricing_signups,
                count(registration_at) as opens,
                count(case when registered_at >= registration_at then 1 end) as completions')->first();

        $jobs = JobListing::withTrashed()->withoutSamples()->where('job_listings.created_at', '<=', $this->end)
            ->select('id', 'employer_id', 'first_submitted_at', 'first_published_at');
        $owners = User::role('employer')->where('users.email', 'not like', '%@carbizjobs.invalid')
            ->whereDoesntHave('roles', fn ($q) => $q->where('name', 'admin'))
            ->whereBetween('users.created_at', $range)
            ->leftJoin('employers as companies', 'companies.user_id', '=', 'users.id')
            ->leftJoinSub($jobs, 'jobs', 'jobs.employer_id', '=', 'companies.id')
            ->toBase()->selectRaw('count(distinct users.id) as signups,
                count(distinct case when users.email_verified_at <= ? then users.id end) as verified,
                count(distinct case when companies.created_at <= ? then users.id end) as setup,
                count(distinct case when jobs.id is not null then users.id end) as drafted,
                count(distinct case when jobs.first_submitted_at <= ? then users.id end) as submitted,
                count(distinct case when jobs.first_published_at <= ? then users.id end) as published',
                array_fill(0, 4, $this->end))->first();

        $payers = DB::table('plan_billings')->where('live', app()->isProduction())
            ->whereNotNull('paid_until')->where('created_at', '<=', $this->end)->select('employer_id')->distinct();
        $companies = Employer::withTrashed()->whereBetween('employers.created_at', $range)
            ->whereHas('user', fn ($q) => $q->where('email', 'not like', '%@carbizjobs.invalid')
                ->whereDoesntHave('roles', fn ($roles) => $roles->where('name', 'admin')))
            ->whereDoesntHave('planGrants', fn ($q) => $q->where('starts_at', '<=', $this->end))
            ->leftJoinSub($payers, 'paid', 'paid.employer_id', '=', 'employers.id')
            ->toBase()->selectRaw('count(*) as companies, count(paid.employer_id) as converted')->first();

        $renewals = $this->billing('plan_renewals')->whereBetween('history.due_at', $range)
            ->selectRaw('count(*) as due, count(renewed_at) as renewed')->first();
        $requests = $this->billing('plan_cancellations')->whereBetween('history.created_at', $range)
            ->selectRaw('reason, count(*) as total, count(resumed_at) as resumed')->groupBy('reason')->get();
        $reasons = [];
        foreach ($requests as $row) {
            $label = SubscriptionHistory::REASONS[$row->reason] ?? 'No reason given';
            $reasons[$label] = (int) $row->total;
        }
        arsort($reasons);

        return array_map('intval', (array) $visits + (array) $owners + (array) $companies + (array) $renewals)
            + ['reasons' => $reasons, 'cancellations' => array_sum($reasons), 'resumed' => (int) $requests->sum('resumed')];
    }

    private function billing(string $table): Builder
    {
        return DB::table($table.' as history')->join('plan_billings as bills', 'bills.id', '=', 'history.plan_billing_id')
            ->join('users as buyers', 'buyers.id', '=', 'bills.user_id')
            ->where('buyers.email', 'not like', '%@carbizjobs.invalid')->where('bills.live', app()->isProduction());
    }
}
