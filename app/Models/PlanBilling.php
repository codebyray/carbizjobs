<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class PlanBilling extends Model
{
    protected $hidden = ['checkout_id', 'customer_id', 'subscription_id', 'price_id'];

    protected function casts(): array
    {
        return [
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

    public function rate(): string
    {
        return '$'.number_format($this->amount_cents / 100, $this->amount_cents % 100 ? 2 : 0).' / '.$this->interval;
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
