<?php

namespace App\Services;

use App\Models\PlanBilling;
use Illuminate\Support\Facades\Cache;
use Stripe\Checkout\Session;
use Stripe\StripeClient;
use Stripe\Subscription;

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
