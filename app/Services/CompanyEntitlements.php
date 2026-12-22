<?php

namespace App\Services;

use App\Models\CompanySubscription;
use App\Models\ContactRequest;
use App\Models\Employer;
use App\Models\PlanBilling;
use App\Models\PlatformSetting;
use App\Models\SubscriptionPlan;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CompanyEntitlements
{
    public readonly ?CompanySubscription $subscription;

    public readonly ?PlanBilling $billing;

    public readonly SubscriptionPlan $plan;

    public readonly bool $enforced;

    private readonly CarbonImmutable $month;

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
