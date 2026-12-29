<?php

namespace App\Actions;

use App\Models\PlanBilling;
use App\Services\BoardNotices;
use App\Services\StripeBilling;
use App\Services\StripeCheckout;
use App\Services\SubscriptionHistory;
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

    private function verifiedSubscription(PlanBilling $bill, string $id, string $customer): Subscription
    {
        $sub = $this->stripe->subscription($id);
        $this->check($sub->id === $id && $sub->livemode === $bill->live && $sub->customer === $customer
            && $sub->metadata !== null && $sub->metadata->cbj_billing === $bill->reference
            && $sub->metadata->company === (string) $bill->employer_id
            && $sub->metadata->plan === (string) ($bill->checkout_plan_id ?? $bill->subscription_plan_id));

        return $sub;
    }

    public function current(PlanBilling $bill): Subscription
    {
        $this->check($bill->live === StripeCheckout::live() && $bill->entitled() && $bill->subscription_id && $bill->customer_id);
        $sub = $this->verifiedSubscription($bill, $bill->subscription_id, $bill->customer_id);
        $this->check($sub->status === 'active' && ! $sub->cancel_at_period_end && ! $sub->cancel_at
            && $sub->collection_method === 'charge_automatically');
        $this->checkPrice($sub, $bill->price_id, $bill->amount_cents, $bill->interval);
        $this->check($sub->items->data[0]->current_period_end === $bill->paid_until->timestamp);

        return $sub;
    }

    private function checkPrice(Subscription $sub, ?string $id, int $amount, string $interval): void
    {
        $item = $sub->items->data[0] ?? null;
        $price = $item?->price;
        $this->check($item && count($sub->items->data) === 1 && ! $sub->items->has_more
            && $item->quantity === 1 && $price?->currency === 'usd' && $price->unit_amount === $amount
            && $price->recurring->interval === $interval && $price->recurring->interval_count === 1
            && $price->id && (! $id || $id === $price->id));
    }

    private function subscriptionFields(PlanBilling $billing, string $id, string $customer): array
    {
        $sub = $this->verifiedSubscription($billing, $id, $customer);
        $fields = ['subscription_id' => $id, 'customer_id' => $customer, 'status' => $sub->status];
        if (in_array($sub->status, ['canceled', 'incomplete_expired'], true)) {
            return $fields + ['closed_at' => now(), 'pending_change' => null, 'payment_failed_at' => null];
        }

        $change = $billing->pending_change;
        $item = $sub->items->data[0] ?? null;
        $switching = $change && ($item?->price?->id ?? null) === $change['price'];
        if ($switching) {
            $this->checkPrice($sub, $change['price'], $change['cents'], $change['interval']);
            $this->check(($change['deferred'] || $item->id === $change['item']) && ! ($sub->pending_update ?? null));
            if ($change['deferred']) {
                $this->check($item->current_period_start >= $change['renewal'] && $change['renewal'] <= now()->timestamp);
            }
        } else {
            $this->checkPrice($sub, $billing->price_id, $billing->amount_cents, $billing->interval);
        }

        $period = $item->current_period_end;
        $cancelAt = $sub->cancel_at ?? ($sub->cancel_at_period_end ? $period : null);
        $fields['cancel_at'] = $cancelAt ? CarbonImmutable::createFromTimestampUTC($cancelAt) : null;
        $fields['payment_failed_at'] = in_array($sub->status, ['past_due', 'unpaid', 'incomplete'], true)
            ? ($billing->payment_failed_at ?? now()) : null;

        if ($switching) {
            $expected = $change['deferred'] || $item->current_period_start >= $change['renewal'] ? $change['cents'] : $change['due'];
            if ($sub->status !== 'active' || ! $this->paid($sub, $expected)) {
                // A schedule may switch the price before its renewal invoice settles.
                // Never grant the new tier or extend the old paid term on that basis.
                return $fields;
            }
            if ($sub->schedule) {
                $this->check($change['deferred'] && $sub->schedule === ($change['schedule'] ?? null)
                    && $this->stripe->scheduleState($billing, $sub->schedule) === 'scheduled');
                $this->stripe->release($sub->schedule, $change['id']);
            }

            return $fields + [
                'checkout_plan_id' => $billing->checkout_plan_id ?? $billing->subscription_plan_id,
                'subscription_plan_id' => $change['plan'], 'plan_name' => $change['name'],
                'price_id' => $change['price'], 'amount_cents' => $change['cents'], 'interval' => $change['interval'],
                'paid_until' => CarbonImmutable::createFromTimestampUTC($period), 'pending_change' => null,
            ];
        }

        if ($change) {
            $fields['pending_change'] = $this->pending($billing, $sub, $change);
        }
        $fields['price_id'] = $item->price->id;
        if ($sub->status === 'active' && $this->paid($sub, $billing->amount_cents)) {
            $fields['paid_until'] = CarbonImmutable::createFromTimestampUTC($period);
        }

        return $fields;
    }

    private function pending(PlanBilling $bill, Subscription $sub, array $change): ?array
    {
        if ($change['deferred'] && $sub->schedule) {
            $state = $this->stripe->scheduleState($bill, $sub->schedule);
            if ($state === 'incomplete') {
                // Another request may still be configuring the second phase.
                if ($change['requested'] < now()->subMinutes(5)->timestamp) {
                    $this->check(($change['schedule'] ?? null) === $sub->schedule);
                    $this->stripe->release($sub->schedule, $change['id']);

                    return null;
                }

                return $change;
            }
            $change['schedule'] = $sub->schedule;
            $change['state'] = 'scheduled';

            return $change;
        }

        if (! $change['deferred'] && $sub->pending_update) {
            $invoice = $sub->latest_invoice;
            $this->check(($invoice->parent->subscription_details->subscription ?? null) === $sub->id
                && $invoice->customer === $sub->customer && $invoice->currency === 'usd'
                && $invoice->amount_due === $change['due'] && $invoice->status === 'open'
                && ($invoice->billing_reason ?? null) === 'subscription_update'
                && $this->hasLine($sub, $change['price']));
            $change['state'] = 'payment';
            $change['invoice'] = $invoice->id;
            $change['expires'] = $sub->pending_update->expires_at;

            return $change;
        }

        // Tolerate events racing the outgoing Stripe call. If it timed out,
        // an authoritative read after the grace window frees an unused reservation.
        return $change['state'] === 'processing' && $change['requested'] >= now()->subMinutes(5)->timestamp
            ? $change : null;
    }

    private function hasLine(Subscription $sub, string $price, ?int $period = null): bool
    {
        foreach ($sub->latest_invoice->lines->data ?? [] as $line) {
            if (($line->pricing->price_details->price ?? null) === $price
                && ($period === null || ($line->period->end ?? null) === $period)) {
                return true;
            }
        }

        return false;
    }

    private function paid(Subscription $sub, int $expected): bool
    {
        $invoice = $sub->latest_invoice;
        $item = $sub->items->data[0];

        return ($invoice->status ?? null) === 'paid' && $invoice->customer === $sub->customer
            && ($invoice->parent->subscription_details->subscription ?? null) === $sub->id
            && $invoice->currency === 'usd' && $invoice->amount_paid === $expected
            && ($invoice->amount_due ?? $expected) === $expected
            && $this->hasLine($sub, $item->price->id, $item->current_period_end);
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
                SubscriptionHistory::record($record);
                $record->revision++;
            }
            $record->synced_at = now();
            $record->saveOrFail();
            if ($record->subscription_id && $record->wasChanged(['status', 'paid_until', 'cancel_at', 'pending_change', 'price_id'])) {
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
