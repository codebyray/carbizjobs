<?php

namespace App\Services;

use App\Models\JobOrder;
use Stripe\Checkout\Session;
use Stripe\StripeClient;

class StripeCheckout
{
    public static function live(): bool
    {
        return str_starts_with((string) config('promotions.stripe_secret'), 'sk_live_');
    }

    public static function enabled(): bool
    {
        $test = str_starts_with((string) config('promotions.stripe_secret'), 'sk_test_');

        return str_starts_with((string) config('promotions.webhook_secret'), 'whsec_')
            && (($test && ! app()->isProduction()) || (self::live() && app()->isProduction() && config('promotions.allow_live')));
    }

    private function client(): StripeClient
    {
        abort_unless(self::enabled(), 503);

        return new StripeClient(config('promotions.stripe_secret'));
    }

    public function create(JobOrder $order): Session
    {
        $metadata = ['cbj_order' => $order->reference, 'upgrade' => $order->type->value];

        return $this->client()->checkout->sessions->create([
            'mode' => 'payment',
            'allowed_payment_method_types' => ['card'],
            'adaptive_pricing' => ['enabled' => false],
            'client_reference_id' => $order->reference,
            'metadata' => $metadata,
            'payment_intent_data' => ['metadata' => $metadata],
            'expires_at' => $order->checkout_expires_at->timestamp,
            'success_url' => route('employer.orders.show', $order->reference),
            'cancel_url' => route('employer.listings.show', $order->job_listing_id).'#upgrades',
            'line_items' => [[
                'quantity' => 1,
                'price_data' => [
                    'currency' => strtolower($order->currency),
                    'unit_amount' => $order->amount_cents,
                    'product_data' => [
                        'name' => 'Car Business Jobs · '.$order->type->label(),
                        'description' => 'Listing #'.$order->job_listing_id.($order->duration_days ? ' · '.$order->duration_days.' days' : ' · One-time placement'),
                    ],
                ],
            ]],
        ], ['idempotency_key' => 'cbj-'.$order->reference]);
    }

    public function retrieve(JobOrder $order): Session
    {
        return $this->client()->checkout->sessions->retrieve($order->checkout_id);
    }

    public function expire(JobOrder $order): Session
    {
        return $this->client()->checkout->sessions->expire($order->checkout_id);
    }
}
