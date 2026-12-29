<?php

namespace App\Services;

use App\Models\PlanBilling;
use Illuminate\Support\Facades\Cache;
use Stripe\Checkout\Session;
use Stripe\StripeClient;
use Stripe\Subscription;
use Stripe\SubscriptionSchedule;
use UnexpectedValueException;

class StripeBilling
{
    public static function selling(): bool
    {
        return config('promotions.subscriptions') && StripeCheckout::enabled();
    }

    protected function client(): StripeClient
    {
        abort_unless(StripeCheckout::enabled(), 503);

        return new StripeClient(config('promotions.stripe_secret'));
    }

    private function returnUrl(PlanBilling $billing): string
    {
        return route('employer.billing.return', [$billing->employer_id, $billing->reference]);
    }

    public function create(PlanBilling $billing): Session
    {
        $metadata = ['cbj_billing' => $billing->reference, 'company' => (string) $billing->employer_id,
            'plan' => (string) $billing->subscription_plan_id];

        return $this->client()->checkout->sessions->create([
            'mode' => 'subscription',
            'allowed_payment_method_types' => ['card'],
            'adaptive_pricing' => ['enabled' => false],
            'client_reference_id' => $billing->reference,
            'metadata' => $metadata,
            'subscription_data' => ['metadata' => $metadata],
            'expires_at' => $billing->checkout_expires_at->timestamp,
            'success_url' => $this->returnUrl($billing),
            'cancel_url' => route('employer.plan', ['company' => $billing->employer_id]),
            'line_items' => [[
                'quantity' => 1,
                'price_data' => [
                    'currency' => 'usd',
                    'unit_amount' => $billing->amount_cents,
                    'recurring' => ['interval' => $billing->interval],
                    'product_data' => ['name' => 'Car Business Jobs · '.$billing->plan_name],
                ],
            ]],
        ] + ($billing->customer_id ? ['customer' => $billing->customer_id] : []),
            ['idempotency_key' => 'cbj-plan-'.$billing->reference]);
    }

    public function session(string $id): Session
    {
        return $this->client()->checkout->sessions->retrieve($id);
    }

    public function expire(string $id): Session
    {
        return $this->client()->checkout->sessions->expire($id);
    }

    // Resolve an ambiguous create timeout before freeing a company's checkout slot.
    public function findSession(PlanBilling $billing): ?Session
    {
        $sessions = $this->client()->checkout->sessions->all(['limit' => 100, 'created' => [
            'gte' => $billing->created_at->timestamp - 300, 'lte' => $billing->checkout_expires_at->timestamp,
        ]]);
        foreach ($sessions->autoPagingIterator() as $session) {
            if ($session->client_reference_id === $billing->reference) {
                return $session;
            }
        }

        return null;
    }

    public function subscription(string $id): Subscription
    {
        return $this->client()->subscriptions->retrieve($id, ['expand' => ['latest_invoice']]);
    }

    // Preview with an inline price. No Stripe catalog or subscription writes until confirmation.
    public function preview(PlanBilling $bill, array $change, string $product): int
    {
        $item = ['id' => $change['item'], 'quantity' => 1];
        if (isset($change['price'])) {
            $item['price'] = $change['price'];
        } else {
            $item['price_data'] = ['currency' => 'usd', 'product' => $product,
                'recurring' => ['interval' => $change['interval']], 'unit_amount' => $change['cents']];
        }

        $invoice = $this->client()->invoices->createPreview([
            'customer' => $bill->customer_id, 'subscription' => $bill->subscription_id,
            'subscription_details' => ['items' => [$item], 'proration_behavior' => 'always_invoice',
                'proration_date' => $change['at']],
        ]);
        if ($invoice->customer !== $bill->customer_id || $invoice->livemode !== $bill->live
            || $invoice->currency !== 'usd' || ! is_int($invoice->amount_due) || $invoice->amount_due < 0
            || $invoice->amount_due > $change['cents']) {
            throw new UnexpectedValueException('Unexpected subscription preview.');
        }

        return $invoice->amount_due;
    }

    public function changePrice(PlanBilling $bill, array $change): string
    {
        $price = $this->client()->prices->create([
            'currency' => 'usd', 'unit_amount' => $change['cents'],
            'product_data' => ['name' => 'Car Business Jobs · '.$change['name']],
            'recurring' => ['interval' => $change['interval']],
        ], ['idempotency_key' => 'cbj-price-'.$change['id']]);

        if (! str_starts_with((string) $price->id, 'price_') || $price->livemode !== $bill->live
            || $price->currency !== 'usd' || $price->unit_amount !== $change['cents']
            || $price->recurring->interval !== $change['interval'] || $price->recurring->interval_count !== 1) {
            throw new UnexpectedValueException('Unexpected recurring price.');
        }

        return $price->id;
    }

    public function switchNow(PlanBilling $bill, array $change): void
    {
        $this->client()->subscriptions->update($bill->subscription_id, [
            'items' => [['id' => $change['item'], 'price' => $change['price'], 'quantity' => 1]],
            'proration_behavior' => 'always_invoice', 'proration_date' => $change['at'],
            'payment_behavior' => 'pending_if_incomplete',
        ], ['idempotency_key' => 'cbj-change-'.$change['id']]);
    }

    public function createSchedule(PlanBilling $bill, array $change): SubscriptionSchedule
    {
        $schedules = $this->client()->subscriptionSchedules;
        $schedule = $schedules->create(['from_subscription' => $bill->subscription_id],
            ['idempotency_key' => 'cbj-schedule-'.$change['id']]);
        $this->checkSchedule($bill, $schedule);

        return $schedule;
    }

    public function scheduleChange(PlanBilling $bill, array $change, SubscriptionSchedule $schedule): void
    {
        $this->client()->subscriptionSchedules->update($schedule->id, [
            'end_behavior' => 'release', 'proration_behavior' => 'none',
            'metadata' => ['cbj_change' => $change['id']],
            'phases' => [
                ['start_date' => $schedule->current_phase->start_date, 'end_date' => $change['renewal'],
                    'items' => [['price' => $bill->price_id, 'quantity' => 1]]],
                ['start_date' => $change['renewal'], 'proration_behavior' => 'none',
                    'duration' => ['interval' => $change['interval'], 'interval_count' => 1],
                    'items' => [['price' => $change['price'], 'quantity' => 1]]],
            ],
        ], ['idempotency_key' => 'cbj-phases-'.$change['id']]);
    }

    public function scheduleState(PlanBilling $bill, string $id): string
    {
        $schedule = $this->client()->subscriptionSchedules->retrieve($id);
        $this->checkSchedule($bill, $schedule);
        $change = $bill->pending_change;
        if (($change['schedule'] ?? $id) !== $id || $schedule->id !== $id) {
            throw new UnexpectedValueException('Subscription schedule was replaced.');
        }
        // A timeout between creating and configuring the schedule leaves only the original phase.
        if (count($schedule->phases) === 1 && count($schedule->phases[0]->items) === 1
            && $schedule->phases[0]->items[0]->price === $bill->price_id && $change['state'] === 'processing') {
            return 'incomplete';
        }

        $next = $schedule->phases[1] ?? null;
        if (count($schedule->phases) !== 2 || $schedule->end_behavior !== 'release'
            || ($schedule->metadata->cbj_change ?? null) !== $change['id']
            || $next?->start_date !== $change['renewal'] || count($next->items) !== 1
            || $next->items[0]->price !== $change['price'] || $next->items[0]->quantity !== 1) {
            throw new UnexpectedValueException('Unexpected subscription schedule.');
        }

        return 'scheduled';
    }

    private function checkSchedule(PlanBilling $bill, SubscriptionSchedule $schedule): void
    {
        if ($schedule->subscription !== $bill->subscription_id || $schedule->customer !== $bill->customer_id
            || $schedule->livemode !== $bill->live || $schedule->status !== 'active') {
            throw new UnexpectedValueException('Subscription schedule mismatch.');
        }
    }

    public function release(string $schedule, string $change): void
    {
        $this->client()->subscriptionSchedules->release($schedule, [], ['idempotency_key' => 'cbj-release-'.$change]);
    }

    public function voidUpdate(string $invoice, string $change): void
    {
        $this->client()->invoices->voidInvoice($invoice, [], ['idempotency_key' => 'cbj-void-'.$change]);
    }

    public function renewal(PlanBilling $billing, bool $cancel): void
    {
        $this->client()->subscriptions->update($billing->subscription_id, ['cancel_at_period_end' => $cancel],
            ['idempotency_key' => 'cbj-renewal-'.$billing->reference.'-'.$billing->revision.'-'.(int) $cancel]);
    }

    public function portal(PlanBilling $billing): string
    {
        $portal = $this->client()->billingPortal;
        // Separate from the account default. Plan changes must go through our catalog.
        $key = 'cbj-portal-v1-'.hash('sha256', config('promotions.stripe_secret'));
        $configuration = Cache::rememberForever($key, fn () => $portal->configurations->create([
            'business_profile' => ['headline' => 'Manage Car Business Jobs billing'],
            'features' => [
                'invoice_history' => ['enabled' => true],
                'payment_method_update' => ['enabled' => true],
                'subscription_cancel' => ['enabled' => false],
                'subscription_update' => ['enabled' => false],
            ],
        ], ['idempotency_key' => $key])->id);

        return $portal->sessions->create([
            'customer' => $billing->customer_id,
            'configuration' => $configuration,
            'return_url' => $this->returnUrl($billing),
        ])->url;
    }
}
