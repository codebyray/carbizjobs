<?php

namespace App\Actions;

use App\Enums\PromotionType;
use App\Models\JobListing;
use App\Models\JobOrder;
use App\Models\PlatformSetting;
use App\Services\StripeCheckout;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Stripe\Checkout\Session;

class StartPromotion
{
    public static function unavailable(JobListing $job, PromotionType $type, Collection $active): ?string
    {
        if (! PlatformSetting::option('paid_upgrades') || $type->cents() < 50 || ! StripeCheckout::enabled()) {
            return 'Checkout is unavailable.';
        }

        if (StripeCheckout::live() && parse_url($job->apply_url, PHP_URL_HOST) === 'carbizjobs.invalid') {
            return 'Sample listings cannot be upgraded with live payments.';
        }

        if ($job->expires_at->lessThanOrEqualTo(now()->addDays($type->days())->addHour())) {
            return $type->days() ? 'This listing has too little time left for '.$type->days().' full days.' : 'This listing expires in under an hour.';
        }

        return self::conflict($type, $active);
    }

    public static function conflict(PromotionType $type, Collection $active): ?string
    {
        foreach ($active as $promotion) {
            $current = $promotion->order->type;
            if ($current === PromotionType::Featured) {
                return 'Already featured.';
            }
            if ($current === PromotionType::Highlighted && $type !== PromotionType::Bump) {
                return 'Highlighting is already active.';
            }
            if ($current === PromotionType::Bump && $type === PromotionType::Bump && $promotion->starts_at->gt(now()->subDay())) {
                return 'Available again 24 hours after the last bump.';
            }
        }

        return null;
    }

    public function handle(JobListing $listing, PromotionType $type, StripeCheckout $stripe): Session
    {
        $order = DB::transaction(function () use ($listing, $type) {
            $job = JobListing::lockForUpdate()->findOrFail($listing->id);
            Gate::authorize('promote', $job);
            $pending = $job->orders()->pending()->first();

            if ($pending) {
                if ($pending->type !== $type || $pending->user_id !== auth()->id()
                    || ! $pending->listing_published_at->eq($job->published_at)) {
                    throw ValidationException::withMessages(['upgrade' => 'Finish or cancel the existing checkout first.']);
                }

                return $pending;
            }

            $reason = self::unavailable($job, $type, $job->promotions()->active()->with('order')->get());
            if ($reason) {
                throw ValidationException::withMessages(['upgrade' => $reason]);
            }

            $order = new JobOrder;
            $order->user_id = auth()->id();
            $order->reference = (string) Str::uuid();
            $order->type = $type;
            $order->amount_cents = $type->cents();
            $order->currency = 'USD';
            $order->duration_days = $type->days();
            $order->listing_published_at = $job->published_at;
            $order->listing_ends_at = $job->expires_at;
            $order->listing_link_type = $job->link_type;
            $order->checkout_expires_at = now()->addHour();
            $job->orders()->save($order);

            return $order;
        });

        // Never hold a database lock over the network. Concurrent requests reuse one Stripe idempotency key.
        if ($order->checkout_id) {
            return $stripe->retrieve($order);
        }

        $session = $stripe->create($order);
        // The owner could have cancelled while Stripe was creating the Session.
        $saved = JobOrder::whereKey($order->id)->whereNull('cancelled_at')->whereNull('checkout_id')
            ->update(['checkout_id' => $session->id]);
        if (! $saved) {
            $order->refresh();
            if ($order->cancelled_at || $order->checkout_id !== $session->id) {
                if (! $order->checkout_id && $session->status === 'open') {
                    $order->checkout_id = $session->id;
                    $stripe->expire($order);
                }

                throw ValidationException::withMessages(['checkout' => 'Checkout changed. Please check your orders.']);
            }
        }

        return $session;
    }
}
