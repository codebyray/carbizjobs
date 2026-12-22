<?php

namespace App\Actions;

use App\Models\PlanBilling;
use App\Services\BoardNotices;
use App\Services\StripeBilling;
use App\Services\StripeCheckout;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Stripe\Checkout\Session;
use Stripe\Subscription;
use UnexpectedValueException;

final class SyncPlanBilling
{
    public function __construct(private StripeBilling $stripe) {}

    // Events and redirects are hints. Always read the latest Stripe state and never
    // hold a database lock across a network call.
    public function refresh(PlanBilling $billing, ?string $sessionId = null): void
    {
        for ($attempt = 0; $attempt < 3; $attempt++) {
            $billing->refresh();
            if ($billing->closed_at) {
                return;
            }
            $this->check($billing->live === StripeCheckout::live());
            if ($billing->subscription_id) {
                $changes = $this->subscriptionFields($billing, $billing->subscription_id, $billing->customer_id);
            } else {
                $id = $billing->checkout_id ?? $sessionId;
                $session = $id ? $this->stripe->session($id) : $this->stripe->findSession($billing);
                if (! $session && $billing->checkout_expires_at->isFuture()) {
                    return;
                }
                $changes = $session ? $this->sessionFields($billing, $session) : ['status' => 'expired', 'closed_at' => now()];
            }
            if ($this->apply($billing, $changes)) {
                return;
            }
        }

        throw new UnexpectedValueException('Concurrent subscription update. Retry synchronization.');
    }

    public function checkout(PlanBilling $billing): ?string
    {
        if ($billing->subscription_id || $billing->closed_at) {
            return null;
        }
        $this->check($billing->live === StripeCheckout::live());
        if (! $billing->checkout_id && $billing->checkout_expires_at->lte(now()->addMinutes(30))) {
            $this->refresh($billing);
            if (! $billing->checkout_id || $billing->closed_at || $billing->subscription_id) {
                return null;
            }
        }
        $session = $billing->checkout_id ? $this->stripe->session($billing->checkout_id) : $this->stripe->create($billing);
        $fields = $this->sessionFields($billing, $session);
        if (! $this->apply($billing, $fields) || $session->status !== 'open') {
            return null;
        }

        return $session->url;
    }

    private function sessionFields(PlanBilling $billing, Session $session): array
    {
        $this->check($session->mode === 'subscription' && $session->metadata !== null && $session->livemode === $billing->live
            && $session->client_reference_id === $billing->reference
            && $session->metadata->cbj_billing === $billing->reference
            && $session->metadata->company === (string) $billing->employer_id
            && $session->metadata->plan === (string) $billing->subscription_plan_id
            && str_starts_with((string) $session->id, 'cs_')
            && (! $billing->checkout_id || $billing->checkout_id === $session->id));
        $fields = ['checkout_id' => $session->id];
        if ($session->status === 'expired') {
            return $fields + ['status' => 'expired', 'closed_at' => now()];
        }
        $this->check($session->currency === 'usd' && $session->amount_total === $billing->amount_cents);
        if ($session->status === 'open') {
            return $fields;
        }
        $this->check($session->status === 'complete' && str_starts_with((string) $session->subscription, 'sub_')
            && str_starts_with((string) $session->customer, 'cus_')
            && (! $billing->customer_id || $session->customer === $billing->customer_id));

        return $fields + $this->subscriptionFields($billing, $session->subscription, $session->customer);
    }

    private function subscriptionFields(PlanBilling $billing, string $id, string $customer): array
    {
        $sub = $this->stripe->subscription($id);
        $this->check($sub->id === $id && $sub->livemode === $billing->live && $sub->customer === $customer
            && $sub->metadata !== null && $sub->metadata->cbj_billing === $billing->reference
            && $sub->metadata->company === (string) $billing->employer_id
            && $sub->metadata->plan === (string) $billing->subscription_plan_id);

        $fields = ['subscription_id' => $id, 'customer_id' => $customer, 'status' => $sub->status];
        if (in_array($sub->status, ['canceled', 'incomplete_expired'], true)) {
            return $fields + ['closed_at' => now()];
        }

        $item = $sub->items->data[0] ?? null;
        $price = $item?->price;
        $this->check($item && count($sub->items->data) === 1 && ! $sub->items->has_more
            && $item->quantity === 1 && $price?->currency === 'usd' && $price->unit_amount === $billing->amount_cents
            && $price->recurring->interval === $billing->interval && $price->recurring->interval_count === 1
            && $price->id && (! $billing->price_id || $billing->price_id === $price->id));
        $period = $item->current_period_end;
        $cancelAt = $sub->cancel_at ?? ($sub->cancel_at_period_end ? $period : null);
        $fields['cancel_at'] = $cancelAt ? CarbonImmutable::createFromTimestampUTC($cancelAt) : null;
        $fields['price_id'] = $price->id;
        if ($sub->status === 'active' && $this->paid($billing, $sub)) {
            $fields['paid_until'] = CarbonImmutable::createFromTimestampUTC($period);
        }

        return $fields;
    }

    private function paid(PlanBilling $billing, Subscription $sub): bool
    {
        $invoice = $sub->latest_invoice;
        $item = $sub->items->data[0];
        $line = $invoice->lines->data[0] ?? null;

        return ($invoice->status ?? null) === 'paid' && $invoice->customer === $sub->customer
            && ($invoice->parent->subscription_details->subscription ?? null) === $sub->id
            && $invoice->currency === 'usd' && $invoice->amount_paid === $billing->amount_cents
            && ($line->pricing->price_details->price ?? null) === $item->price->id
            && $line->period->end === $item->current_period_end;
    }

    private function apply(PlanBilling $billing, array $changes): bool
    {
        return DB::transaction(function () use ($billing, $changes) {
            $record = PlanBilling::lockForUpdate()->findOrFail($billing->id);
            if ($record->revision !== $billing->revision || $record->closed_at) {
                return false;
            }
            $record->forceFill($changes);
            if ($record->isDirty()) {
                $record->revision++;
            }
            $record->synced_at = now();
            $record->saveOrFail();
            if ($record->subscription_id && $record->wasChanged(['status', 'paid_until', 'cancel_at'])) {
                BoardNotices::billing($record);
            }
            $billing->refresh();

            return true;
        });
    }

    private function check(bool $valid): void
    {
        if (! $valid) {
            throw new UnexpectedValueException('Stripe billing details did not match the company checkout.');
        }
    }
}
