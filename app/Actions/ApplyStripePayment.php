<?php

namespace App\Actions;

use App\Models\JobListing;
use App\Models\JobOrder;
use App\Models\JobPromotion;
use App\Services\BoardNotices;
use App\Services\StripeCheckout;
use Illuminate\Support\Facades\DB;
use Stripe\Charge;
use Stripe\Checkout\Session;

class ApplyStripePayment
{
    public function session(JobOrder $order, Session $session): void
    {
        DB::transaction(function () use ($order, $session) {
            $job = JobListing::lockForUpdate()->find($order->job_listing_id);
            $order = JobOrder::lockForUpdate()->findOrFail($order->id);
            abort_unless($order->checkout_id && $session->id === $order->checkout_id
                && $session->livemode === StripeCheckout::live() && $session->mode === 'payment'
                && $session->client_reference_id === $order->reference
                && $session->metadata->cbj_order === $order->reference
                && $session->metadata->upgrade === $order->type->value
                && $session->currency === strtolower($order->currency)
                && $session->amount_total === $order->amount_cents, 422);

            if ($order->paid_at || $order->refunded_at) {
                return;
            }

            if ($session->status === 'expired') {
                $order->cancelled_at ??= now();
                $order->save();

                return;
            }

            if ($session->status !== 'complete' || $session->payment_status !== 'paid') {
                return;
            }

            abort_unless(is_string($session->payment_intent) && str_starts_with($session->payment_intent, 'pi_')
                && (! $order->payment_id || $session->payment_intent === $order->payment_id), 422);

            $order->payment_id = $session->payment_intent;
            $order->paid_at = now();
            $order->review_reason = $this->problem($job, $order);
            $order->save();
            BoardNotices::paid($order);
            if ($order->review_reason) {
                return;
            }

            $promotion = new JobPromotion;
            $promotion->starts_at = $order->paid_at;
            $promotion->ends_at = $order->duration_days
                ? $order->paid_at->addDays($order->duration_days) : $job->expires_at;
            $order->promotion()->save($promotion);
        });
    }

    private function problem(?JobListing $job, JobOrder $order): ?string
    {
        if ($order->cancelled_at || ! $job || ! $order->user_id || $job->employer?->user_id !== $order->user_id
            || ! JobListing::visible()->whereKey($job->id)->exists()
            || ! $order->listing_published_at->eq($job->published_at)) {
            return 'The original listing was unavailable when payment arrived.';
        }

        if ($order->paid_at->addDays($order->duration_days)->gt($job->expires_at)) {
            return 'The listing cannot provide the entire placement period.';
        }

        return StartPromotion::conflict($order->type, $job->promotions()->active()->with('order')->get());
    }

    public function refund(JobOrder $order, Charge $charge): void
    {
        DB::transaction(function () use ($order, $charge) {
            $order = JobOrder::lockForUpdate()->findOrFail($order->id);
            abort_unless($charge->livemode === StripeCheckout::live()
                && $charge->metadata->cbj_order === $order->reference
                && $charge->metadata->upgrade === $order->type->value
                && $charge->amount === $order->amount_cents && $charge->currency === strtolower($order->currency)
                && is_string($charge->payment_intent) && str_starts_with($charge->payment_intent, 'pi_')
                && (! $order->payment_id || $order->payment_id === $charge->payment_intent), 422);

            // Stripe can deliver a refund before Checkout completion, or deliver older totals again.
            $order->payment_id = $charge->payment_intent;
            $order->refunded_cents = max($order->refunded_cents, $charge->amount_refunded);
            if ($order->refunded_cents === $order->amount_cents) {
                $order->paid_at ??= now();
                $order->refunded_at ??= now();
                $order->review_reason = null;
                $order->promotion()->whereNull('revoked_at')->update(['revoked_at' => now()]);
            }
            $order->save();
            if ($order->wasChanged('refunded_cents')) {
                BoardNotices::refunded($order);
            }
        });
    }
}
