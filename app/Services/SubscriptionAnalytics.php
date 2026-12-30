<?php

namespace App\Services;

use App\Enums\EmployerStatus;
use App\Enums\PromotionType;
use App\Models\CompanySubscription;
use App\Models\Employer;
use App\Models\JobOrder;
use App\Models\PlanBilling;
use App\Models\SubscriptionPlan;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

final class SubscriptionAnalytics
{
    private readonly CarbonImmutable $end;

    private readonly CarbonImmutable $start;

    private readonly CarbonImmutable $prior;

    public function __construct(private readonly int $days)
    {
        $this->end = CarbonImmutable::now('UTC');
        $this->start = $this->end->startOfDay()->subDays($days - 1);
        $this->prior = $this->start->subDays($days);
    }

    public function report(): array
    {
        $plans = SubscriptionPlan::orderBy('monthly_cents')->orderBy('id')->get()->mapWithKeys(fn ($plan) => [
            $plan->id => ['name' => $plan->name, 'monthly' => 0, 'annual' => 0, 'arr' => 0, 'grants' => 0],
        ])->all();
        $queues = ['attention' => 0, 'ending' => 0, 'renewing' => 0, 'checkout' => 0];
        $endingArr = 0;
        $overdue = 0;
        $groups = $this->agreements()->groupBy('subscription_plan_id', 'cadence', 'bucket')
            ->select('subscription_plan_id', 'cadence', 'bucket')
            ->selectRaw("count(*) as agreements, sum(amount_cents) as cents,
                count(case when status in ('past_due', 'unpaid') then 1 end) as overdue")->get();

        // Annualize in integer cents before converting the total to a monthly rate.
        foreach ($groups as $group) {
            $queues[$group->bucket] += (int) $group->agreements;
            $overdue += (int) $group->overdue;
            if (! in_array($group->bucket, ['renewing', 'ending'], true)) {
                continue;
            }
            $annual = $group->cadence === 'year';
            $arr = (int) $group->cents * ($annual ? 1 : 12);
            $plans[$group->subscription_plan_id][$annual ? 'annual' : 'monthly'] += (int) $group->agreements;
            $plans[$group->subscription_plan_id]['arr'] += $arr;
            if ($group->bucket === 'ending') {
                $endingArr += $arr;
            }
        }

        $paidCompanies = $this->agreements()->whereIn('bucket', ['renewing', 'ending'])->select('employer_id');
        $grants = CompanySubscription::current()->whereNotIn('employer_id', $paidCompanies)
            ->groupBy('subscription_plan_id')->selectRaw('subscription_plan_id, count(distinct employer_id) as companies')
            ->toBase()->pluck('companies', 'subscription_plan_id');
        foreach ($grants as $plan => $count) {
            $plans[$plan]['grants'] = (int) $count;
        }

        $access = Employer::where('status', EmployerStatus::Active)
            ->leftJoinSub($paidCompanies->distinct(), 'paid', 'paid.employer_id', '=', 'employers.id')
            ->leftJoinSub(CompanySubscription::current()->select('employer_id')->distinct(), 'grants', 'grants.employer_id', '=', 'employers.id')
            ->toBase()->selectRaw('count(*) as companies, count(paid.employer_id) as subscribers,
                count(case when paid.employer_id is null and grants.employer_id is null then 1 end) as standard')->first();
        $total = (int) $access->companies;
        $paid = (int) $access->subscribers;
        $free = (int) $access->standard;

        return [
            'days' => $this->days, 'start' => $this->start, 'end' => $this->end,
            'plans' => $plans, 'queues' => $queues, 'overdue' => $overdue, 'live' => app()->isProduction(),
            'arr' => array_sum(array_column($plans, 'arr')), 'endingArr' => $endingArr,
            'adoption' => ['total' => $total, 'paid' => $paid, 'complimentary' => $total - $free - $paid, 'free' => $free],
            'activity' => $this->activity(), 'credits' => $this->credits(),
        ];
    }

    // Classify open terms once for both the summary and the authorized company drill-down.
    // Match PlanBilling::entitled(), including the exact paid and cancellation boundaries.
    private function agreements(): Builder
    {
        $terms = PlanBilling::where('live', app()->isProduction())->whereNull('closed_at')->where('created_at', '<=', $this->end)
            ->select(['employer_id', 'subscription_plan_id', 'interval as cadence', 'amount_cents', 'status',
                'paid_until', 'cancel_at', 'checkout_expires_at', 'synced_at'])
            ->selectRaw("case
                when status = 'checkout' and checkout_expires_at > ? then 'checkout'
                when status = 'active' and paid_until > ? and (cancel_at is null or cancel_at > ?)
                    then case when cancel_at is null then 'renewing' else 'ending' end
                else 'attention' end as bucket", [$this->end, $this->end, $this->end]);

        return DB::query()->fromSub($terms->toBase(), 'terms');
    }

    public function companies(string $queue): LengthAwarePaginator
    {
        $order = match ($queue) {
            'ending' => 'cancel_at', 'renewing' => 'paid_until', 'checkout' => 'checkout_expires_at', default => 'synced_at',
        };

        return $this->agreements()->where('bucket', $queue)
            ->join('employers', 'employers.id', '=', 'terms.employer_id')->whereNull('employers.deleted_at')
            ->select('terms.*', 'employers.name')->orderBy('terms.'.$order)->orderBy('terms.employer_id')
            ->paginate(10)->appends(['days' => $this->days, 'queue' => $queue])->fragment('billing-queue');
    }

    private function activity(): array
    {
        // Cohorts use checkout creation, because the first invoice date is not stored.
        $terms = PlanBilling::where('live', app()->isProduction())->where('created_at', '<=', $this->end);
        $started = (clone $terms)->where('created_at', '>=', $this->prior)->toBase()
            ->selectRaw('count(case when created_at >= ? then 1 end) as recent,
                count(case when created_at < ? then 1 end) as prior,
                count(case when created_at >= ? and paid_until is not null then 1 end) as converted,
                count(case when created_at < ? and paid_until is not null then 1 end) as prior_converted',
                array_fill(0, 4, $this->start))->first();
        $ended = $terms->where('status', 'canceled')->whereNotNull('paid_until')
            ->whereBetween('closed_at', [$this->prior, $this->end])->toBase()
            ->selectRaw('count(case when closed_at >= ? then 1 end) as recent,
                count(case when closed_at < ? then 1 end) as prior', [$this->start, $this->start])->first();

        return [
            'Checkouts started' => [(int) $started->recent, (int) $started->prior],
            'Converted to paid' => [(int) $started->converted, (int) $started->prior_converted],
            'Paid subscriptions ended' => [(int) $ended->recent, (int) $ended->prior],
        ];
    }

    private function credits(): array
    {
        $usage = JobOrder::whereNotNull('credit_month')->whereNull('referral_id')->whereBetween('created_at', [$this->prior, $this->end])
            ->groupBy('type')->toBase()->selectRaw('type,
                count(case when created_at >= ? then 1 end) as recent,
                count(case when created_at < ? then 1 end) as prior,
                count(distinct case when created_at >= ? then credit_employer_id end) as companies',
                array_fill(0, 3, $this->start))->get()->keyBy('type');
        $credits = [];
        foreach (PromotionType::cases() as $type) {
            $row = $usage->get($type->value);
            $credits[$type->label()] = [(int) ($row->recent ?? 0), (int) ($row->prior ?? 0), (int) ($row->companies ?? 0)];
        }

        return $credits;
    }
}
