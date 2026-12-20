<?php

namespace App\Models;

use App\Enums\LinkType;
use App\Enums\PromotionType;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class JobOrder extends Model
{
    protected function casts(): array
    {
        return [
            'type' => PromotionType::class,
            'checkout_expires_at' => 'datetime',
            'listing_published_at' => 'datetime',
            'listing_ends_at' => 'datetime',
            'listing_link_type' => LinkType::class,
            'paid_at' => 'datetime',
            'refunded_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    #[Scope]
    protected function pending(Builder $query): void
    {
        $query->whereNotNull('reference')->whereNull('paid_at')->whereNull('cancelled_at')
            ->where('checkout_expires_at', '>', now());
    }

    public function amount(): string
    {
        return '$'.number_format($this->amount_cents / 100, 2).' '.$this->currency;
    }

    public function statusLabel(): string
    {
        return match (true) {
            $this->refunded_at !== null => 'Refunded',
            $this->review_reason !== null => 'Needs review',
            $this->refunded_cents > 0 => 'Partially refunded',
            $this->paid_at !== null => 'Paid',
            $this->cancelled_at !== null => 'Cancelled',
            $this->checkout_expires_at?->lessThanOrEqualTo(now()) => 'Expired',
            default => 'Awaiting payment',
        };
    }

    public function jobListing(): BelongsTo
    {
        return $this->belongsTo(JobListing::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function promotion(): HasOne
    {
        return $this->hasOne(JobPromotion::class);
    }
}
