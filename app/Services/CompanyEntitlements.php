<?php

namespace App\Services;

use App\Enums\PromotionType;
use App\Models\CompanySubscription;
use App\Models\ContactRequest;
use App\Models\Employer;
use App\Models\JobOrder;
use App\Models\PlanBilling;
use App\Models\PlatformSetting;
use App\Models\Referral;
use App\Models\SubscriptionPlan;
use Carbon\CarbonImmutable;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CompanyEntitlements
{
    public readonly ?CompanySubscription $subscription;

    public readonly ?PlanBilling $billing;

    public readonly SubscriptionPlan $plan;

    public readonly bool $enforced;

    public readonly CarbonImmutable $month;

    public function __construct(private Employer $company)
    {
        $this->month = CarbonImmutable::now('UTC')->startOfMonth();
        $this->subscription = $company->planGrants()->current()->with('plan')->first();
        $this->billing = $company->openBilling()->with('plan')->first();
        $this->plan = $this->billing?->entitled() ? $this->billing->plan : ($this->subscription?->plan ?? SubscriptionPlan::free());
        $this->enforced = PlatformSetting::option('enforce_plans');
    }

    // Product entitlements are checked in addition to authorization and company approval.
    public function allows(string $feature): bool
    {
        return isset(SubscriptionPlan::FEATURES[$feature]) && (! $this->enforced || $this->plan->{$feature});
    }

    /** @return array<string, array{limit:int, used:int, remaining:int}> */
    public function promotionCredits(): array
    {
        // A plan change replaces the limit, never the company's usage for this UTC month.
        // Disabling recruiting limits does not grant unlimited promotions.
        $usage = JobOrder::where('credit_employer_id', $this->company->id)
            ->whereNull('referral_id')
            ->where('credit_month', $this->month->toDateString())
            ->groupBy('type')->selectRaw('type, max(credit_number) as spent')->toBase()->pluck('spent', 'type');

        $balances = [];
        foreach (PromotionType::cases() as $type) {
            $limit = $this->plan->{$type->value.'_credits'};
            $used = (int) $usage->get($type->value, 0);
            $balances[$type->value] = ['limit' => $limit, 'used' => $used, 'remaining' => max(0, $limit - $used)];
        }

        return $balances;
    }

    public function referralCredits(): Collection
    {
        return Referral::availableFor($this->company)->oldest('expires_at')->oldest('id')
            ->get(['id', 'reward_type', 'expires_at'])->groupBy(fn (Referral $credit) => $credit->reward_type->value);
    }

    public function creditHistory(): LengthAwarePaginator
    {
        return JobOrder::where('credit_employer_id', $this->company->id)->whereNotNull('credit_month')
            ->with(['promotion', 'jobListing:id,employer_id'])->latest('id')
            ->paginate(5, pageName: 'credits')->withQueryString()->fragment('promotion-credits');
    }

    public function contacts(): int
    {
        return DB::table('company_contact_usage')->where('employer_id', $this->company->id)
            ->where('month', $this->month->toDateString())->value('contacts')
            ?? ContactRequest::where('employer_id', $this->company->id)->where('created_at', '>=', $this->month)
                ->where('created_at', '<', $this->month->addMonth())->count();
    }

    // Called under the company row lock in the same transaction as the new request.
    public function consumeContact(): void
    {
        $used = $this->contacts();
        if ($this->enforced && $used >= $this->plan->monthly_contacts) {
            throw ValidationException::withMessages(['limit' => 'This company has reached its monthly contact limit. Check Plan and usage for details.'])->status(429);
        }

        DB::table('company_contact_usage')->updateOrInsert([
            'employer_id' => $this->company->id, 'month' => $this->month->toDateString(),
        ], ['contacts' => $used + 1]);
    }

    public function seats(bool $includeInvitations = true): int
    {
        return $this->company->hiringMembers()->where('owner_id', $this->company->user_id)
            ->where(fn ($q) => $q->whereNotNull('accepted_at')
                ->when($includeInvitations, fn ($q) => $q->orWhere('expires_at', '>', now())))->count();
    }

    public function requireSeat(bool $accepting = false): void
    {
        if ($this->enforced && $this->seats(! $accepting) >= $this->plan->team_seats) {
            throw ValidationException::withMessages(['team' => 'This company has no available hiring team seats. The owner can review Plan and usage.']);
        }
    }
}
