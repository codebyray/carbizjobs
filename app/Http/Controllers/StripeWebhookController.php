<?php

namespace App\Http\Controllers;

use App\Actions\ApplyStripePayment;
use App\Models\JobOrder;
use App\Services\PlatformSignals;
use App\Services\StripeCheckout;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Stripe\Charge;
use Stripe\Checkout\Session;
use Stripe\Exception\SignatureVerificationException;
use Stripe\Webhook;
use Throwable;

class StripeWebhookController
{
    public function __invoke(Request $request, ApplyStripePayment $payments): Response
    {
        abort_unless(StripeCheckout::enabled(), 503);
        try {
            $event = Webhook::constructEvent(
                $request->getContent(),
                (string) $request->header('Stripe-Signature'),
                config('promotions.webhook_secret'),
            );
        } catch (SignatureVerificationException|\UnexpectedValueException) {
            return response('Invalid webhook', 400);
        }

        $object = $event->data->object;
        $reference = $object->metadata->cbj_order ?? null;
        if (! $reference || $event->livemode !== StripeCheckout::live()) {
            return response()->noContent();
        }

        $order = JobOrder::where('reference', $reference)->first();
        if (! $order) {
            return response()->noContent();
        }

        try {
            if ($event->type === 'charge.refunded' && $object instanceof Charge) {
                $payments->refund($order, $object);
            } elseif (in_array($event->type, ['checkout.session.completed', 'checkout.session.async_payment_succeeded', 'checkout.session.expired'], true)
                && $object instanceof Session) {
                $payments->session($order, $object);
            }
        } catch (Throwable $error) {
            // Only verified events matched to this site's orders reach this point.
            PlatformSignals::record('stripe:exception', false);
            throw $error;
        }

        return response()->noContent();
    }
}
