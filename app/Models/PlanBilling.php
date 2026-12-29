<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class PlanBilling extends Model
{
    protected $hidden = ['checkout_id', 'customer_id', 'subscription_id', 'price_id', 'pending_change'];

    protected function casts(): array
    {
        return [
            'pending_change' => 'array', 'payment_failed_at' => 'immutable_datetime',
            'amount_cents' => 'integer', 'live' => 'boolean', 'revision' => 'integer',
            'checkout_expires_at' => 'immutable_datetime', 'paid_until' => 'immutable_datetime',
            'cancel_at' => 'immutable_datetime', 'closed_at' => 'immutable_datetime', 'synced_at' => 'immutable_datetime',
        ];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class, 'subscription_plan_id');
    }

    public function entitled(): bool
    {
        return $this->live === app()->isProduction() && ! $this->closed_at && $this->status === 'active' && $this->paid_until?->isFuture()
            && (! $this->cancel_at || $this->cancel_at->isFuture());
    }

    public function canChange(): bool
    {
        return $this->entitled() && ! $this->cancel_at && ! $this->pending_change
            && $this->subscription_id && $this->price_id && $this->paid_until->gt(now()->addMinutes(5));
    }

    public function changeRate(): ?string
    {
        $change = $this->pending_change;

        return $change ? SubscriptionPlan::usd($change['cents']).' / '.$change['interval'] : null;
    }

    public function rate(): string
    {
        return SubscriptionPlan::usd($this->amount_cents).' / '.$this->interval;
    }

    public function label(): string
    {
        return match ($this->status) {
            'checkout' => 'Checkout pending',
            'active' => $this->entitled() ? ($this->cancel_at ? 'Cancellation scheduled' : 'Active') : 'Awaiting payment confirmation',
            'past_due', 'unpaid' => 'Payment overdue',
            'incomplete' => 'Payment incomplete',
            'expired', 'incomplete_expired' => 'Expired',
            'canceled' => 'Canceled',
            default => 'Billing needs attention',
        };
    }
}
