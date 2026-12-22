<?php

namespace App\Actions;

use App\Enums\EmployerStatus;
use App\Models\PlanBilling;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\StripeBilling;
use App\Services\StripeCheckout;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class StartPlanCheckout
{
    public function reserve(User $owner, int $company, array $data): PlanBilling
    {
        abort_unless(StripeBilling::selling(), 503);

        return DB::transaction(function () use ($owner, $company, $data) {
            $user = User::lockForUpdate()->findOrFail($owner->id);
            $business = $user->employers()->where('status', EmployerStatus::Active)->lockForUpdate()->findOrFail($company);
            if ($business->planGrants()->current()->exists()) {
                throw ValidationException::withMessages(['plan' => 'Complimentary access is already active for this company.']);
            }
            $pending = $business->openBilling()->lockForUpdate()->first();
            if ($pending) {
                if ($pending->user_id !== $user->id || $pending->status !== 'checkout'
                    || $pending->subscription_plan_id !== (int) $data['plan'] || $pending->interval !== $data['interval']
                    || $pending->live !== StripeCheckout::live()) {
                    throw ValidationException::withMessages(['plan' => 'This company already has a checkout or subscription. Review Plan and usage.']);
                }

                return $pending;
            }

            $plan = SubscriptionPlan::catalog()->where('is_free', false)->lockForUpdate()->find($data['plan']);
            if (! $plan || $plan->revision !== (int) $data['revision']) {
                throw ValidationException::withMessages(['plan' => 'This plan changed. Review the current price and try again.']);
            }
            $previous = PlanBilling::where('employer_id', $company)->where('user_id', $user->id)
                ->where('live', StripeCheckout::live())->whereNotNull('customer_id')->latest('id')->first();

            return PlanBilling::forceCreate([
                'reference' => (string) Str::uuid(), 'user_id' => $user->id, 'employer_id' => $company,
                'subscription_plan_id' => $plan->id, 'plan_name' => $plan->name, 'interval' => $data['interval'],
                'amount_cents' => $data['interval'] === 'year' ? $plan->annual_cents : $plan->monthly_cents,
                'live' => StripeCheckout::live(), 'customer_id' => $previous?->customer_id,
                'status' => 'checkout', 'checkout_expires_at' => now()->addHour(), 'revision' => 0,
            ]);
        }, 3);
    }
}
