<?php

namespace App\Actions;

use App\Models\PlanBilling;
use Stripe\Checkout\Session;
use Stripe\Event;
use Stripe\Invoice;
use Stripe\Subscription;

final class HandleSubscriptionEvent
{
    public const EVENTS = [
        'customer.subscription.pending_update_applied', 'customer.subscription.pending_update_expired',
        'customer.subscription.created', 'customer.subscription.updated', 'customer.subscription.deleted',
        'customer.subscription.paused', 'customer.subscription.resumed', 'invoice.paid',
        'invoice.payment_failed', 'invoice.payment_action_required', 'invoice.voided', 'invoice.marked_uncollectible',
    ];

    public function __construct(private SyncPlanBilling $sync) {}

    public function handle(Event $event): void
    {
        $object = $event->data->object;
        $query = PlanBilling::where('live', $event->livemode)->whereNull('closed_at');
        $sessionId = null;
        if ($object instanceof Session && $object->mode === 'subscription' && in_array($event->type, [
            'checkout.session.completed', 'checkout.session.expired', 'checkout.session.async_payment_succeeded',
            'checkout.session.async_payment_failed',
        ], true)) {
            $reference = $object->metadata->cbj_billing ?? null;
            if (! $reference || $reference !== $object->client_reference_id) {
                return;
            }
            $sessionId = $object->id;
            $billing = $query->where('reference', $reference)->first();
            if ($billing?->checkout_id && $billing->checkout_id !== $sessionId) {
                return;
            }
        } elseif (in_array($event->type, self::EVENTS, true)) {
            $id = match (true) {
                $object instanceof Subscription => $object->id,
                $object instanceof Invoice => $object->parent->subscription_details->subscription ?? $object->subscription ?? null,
                default => null,
            };
            if (! is_string($id) || $id === '') {
                return;
            }
            $billing = $query->where('subscription_id', $id)->first();
        } else {
            return;
        }

        if ($billing) {
            $this->sync->refresh($billing, $sessionId);
        }
    }
}
