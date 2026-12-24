<?php

namespace App\Models;

use App\Enums\PromotionType;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JobPromotion extends Model
{
    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(JobOrder::class, 'job_order_id');
    }

    #[Scope]
    protected function active(Builder $query, ?PromotionType $type = null): void
    {
        $now = now();
        $query->where('starts_at', '<=', $now)
            ->where('ends_at', '>', $now)
            ->whereNull('revoked_at')
            ->whereHas('order', fn (Builder $order) => $order
                ->when($type, fn (Builder $q) => $q->where('type', $type))
                ->where(fn (Builder $funding) => $funding->where('paid_at', '<=', $now)
                    ->orWhereNotNull('credit_month'))
                ->whereNull('refunded_at')
                ->whereNull('cancelled_at')
                ->whereHas('jobListing', fn (Builder $job) => $job->visible()));
    }
}
