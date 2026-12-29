<?php

namespace App\Services;

use App\Models\PlanBilling;
use Illuminate\Support\Facades\DB;

final class SubscriptionHistory
{
    public const REASONS = [
        'finished' => 'Hiring is complete',
        'seasonal' => 'Hiring is on hold',
        'cost' => 'Too expensive',
        'results' => 'Too few qualified applicants',
        'features' => 'Missing features',
        'alternative' => 'Switched to another service',
        'other' => 'Other',
    ];

    // Called under the billing row lock, before saving a verified Stripe transition.
    public static function record(PlanBilling $bill): void
    {
        if (! $bill->paid_until) {
            return;
        }

        if ($bill->isDirty('paid_until')) {
            $previous = $bill->getOriginal('paid_until');
            if ($previous) {
                $term = DB::table('plan_renewals')->where('plan_billing_id', $bill->id)->where('due_at', $previous);
                $change = $bill->getOriginal('pending_change');
                if ($bill->paid_until->lt($previous) || ($change && ! $change['deferred'] && $bill->isDirty('price_id'))) {
                    // A mid-term interval switch replaces the future due date.
                    $term->delete();
                } else {
                    $term->whereNull('renewed_at')->update(['renewed_at' => now()]);
                }
            }
            DB::table('plan_renewals')->insertOrIgnore(['plan_billing_id' => $bill->id, 'due_at' => $bill->paid_until]);
        }

        if ($bill->closed_at || ! $bill->isDirty('cancel_at')) {
            return;
        }
        $requests = DB::table('plan_cancellations')->where('plan_billing_id', $bill->id)->whereNull('resumed_at');
        if (! $bill->cancel_at) {
            $requests->update(['resumed_at' => now()]);
        } elseif ($bill->getOriginal('cancel_at')) {
            $requests->update(['cancel_at' => $bill->cancel_at]);
        } else {
            DB::table('plan_cancellations')->insert([
                'plan_billing_id' => $bill->id, 'created_at' => now(), 'cancel_at' => $bill->cancel_at,
            ]);
        }
    }

    // A webhook may have recorded the cancellation before the controller refreshed it.
    public static function feedback(PlanBilling $bill, string $reason): void
    {
        DB::table('plan_cancellations')->where('plan_billing_id', $bill->id)->whereNull('resumed_at')
            ->where('cancel_at', $bill->cancel_at)->whereNull('reason')->update(['reason' => $reason]);
    }
}
