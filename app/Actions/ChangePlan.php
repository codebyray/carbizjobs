<?php

namespace App\Actions;

use App\Enums\EmployerStatus;
use App\Models\Employer;
use App\Models\PlanBilling;
use App\Models\SubscriptionPlan;
use App\Services\StripeBilling;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Stripe\SubscriptionItem;

final class ChangePlan
{
    public function __construct(private StripeBilling $stripe, private SyncPlanBilling $sync) {}

    public function preview(PlanBilling $bill, array $data): array
    {
        $target = $this->target($bill, $data);
        $item = $this->item($bill);
        $quote = $target + [
            'id' => (string) Str::uuid(), 'revision' => $bill->revision, 'item' => $item->id,
            'at' => now()->timestamp, 'renewal' => $bill->paid_until->timestamp,
        ];
        $quote['due'] = $quote['deferred'] ? 0 : $this->stripe->preview($bill, $quote, $item->price->product);

        return $quote;
    }

    // The quote comes only from server-side session storage. Recheck the contract,
    // catalog and Stripe amount before reserving a single change on the agreement.
    public function confirm(PlanBilling $bill, array $quote): void
    {
        $this->ensure($bill->revision === $quote['revision'] && $quote['at'] > now()->subMinutes(5)->timestamp
            && $quote['renewal'] === $bill->paid_until?->timestamp);
        foreach ($this->target($bill, $quote) as $field => $value) {
            $this->ensure($value === $quote[$field]);
        }
        $item = $this->item($bill);
        $this->ensure($quote['item'] === $item->id);
        $quote['price'] = $this->stripe->changePrice($bill, $quote);
        if (! $quote['deferred']) {
            $this->ensure($quote['due'] === $this->stripe->preview($bill, $quote, $item->price->product));
        }

        DB::transaction(function () use ($bill, $quote) {
            $record = PlanBilling::lockForUpdate()->findOrFail($bill->id);
            $this->ensure($record->revision === $quote['revision'] && $record->canChange());
            $record->pending_change = $quote + ['state' => 'processing', 'requested' => now()->timestamp];
            // Save before contacting Stripe so a webhook can identify the exact expected price.
            $record->revision++;
            $record->saveOrFail();
        });

        if ($quote['deferred']) {
            $schedule = $this->stripe->createSchedule($bill, $quote);
            // Remember the schedule we created before configuring it. Only this exact
            // schedule may be released automatically if the second request times out.
            DB::transaction(function () use ($bill, $quote, $schedule) {
                $record = PlanBilling::lockForUpdate()->findOrFail($bill->id);
                $this->ensure(($record->pending_change['id'] ?? null) === $quote['id'] && ! $record->closed_at);
                $record->pending_change = $record->pending_change + ['schedule' => $schedule->id];
                $record->revision++;
                $record->saveOrFail();
            });
            $this->stripe->scheduleChange($bill, $quote, $schedule);
        } else {
            $this->stripe->switchNow($bill, $quote);
        }
        $this->sync->refresh($bill);
    }

    private function target(PlanBilling $bill, array $data): array
    {
        $company = Employer::where('user_id', $bill->user_id)->where('status', EmployerStatus::Active)->find($bill->employer_id);
        $this->ensure(StripeBilling::selling() && $bill->canChange() && $company && ! $company->planGrants()->current()->exists());
        $plan = SubscriptionPlan::catalog()->where('is_free', false)->find($data['plan']);
        $interval = $data['interval'];
        $this->ensure($plan && $plan->revision === (int) $data['plan_revision']
            && ($plan->id !== $bill->subscription_plan_id || $interval !== $bill->interval));
        $cents = $interval === 'year' ? $plan->annual_cents : $plan->monthly_cents;
        $this->ensure($cents > 0);

        return [
            'plan' => $plan->id, 'plan_revision' => $plan->revision, 'name' => $plan->name,
            'cents' => $cents, 'interval' => $interval,
            'deferred' => ($bill->interval === 'year' && $interval === 'month')
                || $plan->monthly_cents < $bill->plan->monthly_cents
                || ($interval === $bill->interval && $cents <= $bill->amount_cents),
        ];
    }

    private function item(PlanBilling $bill): SubscriptionItem
    {
        $sub = $this->sync->current($bill);
        $item = $sub->items->data[0];
        $this->ensure(! $sub->pending_update && ! $sub->schedule && str_starts_with((string) $item->id, 'si_')
            && str_starts_with((string) $item->price->product, 'prod_') && $item->current_period_start <= now()->timestamp);

        return $item;
    }

    public function undo(PlanBilling $bill): void
    {
        $change = $bill->pending_change;
        $this->ensure($change && $bill->entitled() && $change['renewal'] > now()->timestamp);
        $sub = $this->sync->current($bill);
        if ($change['state'] === 'scheduled') {
            $this->ensure($sub->schedule === $change['schedule'] && $this->stripe->scheduleState($bill, $sub->schedule) === 'scheduled');
            $this->stripe->release($sub->schedule, $change['id']);
        } else {
            $this->ensure($change['state'] === 'payment' && $sub->pending_update
                && $sub->latest_invoice->id === $change['invoice'] && $sub->latest_invoice->status === 'open');
            $this->stripe->voidUpdate($change['invoice'], $change['id']);
        }
        $this->sync->refresh($bill);
    }

    private function ensure(bool $valid): void
    {
        if (! $valid) {
            throw ValidationException::withMessages(['plan' => 'This change is no longer available. Check status and preview the current price again.']);
        }
    }
}
