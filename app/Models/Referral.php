<?php

namespace App\Models;

use App\Enums\PromotionType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

final class Referral extends Model
{
    public const STATUSES = [
        'registered' => 'Candidate signup', 'pending' => 'Awaiting first job',
        'rewarded' => 'Reward issued', 'capped' => 'Monthly limit reached', 'blocked' => 'Ineligible',
    ];

    public const FILTERS = self::STATUSES + [
        'available' => 'Available credit', 'redeemed' => 'Redeemed credit', 'expired' => 'Expired credit',
    ];

    protected $casts = [
        'reward_type' => PromotionType::class, 'qualified_at' => 'immutable_datetime', 'expires_at' => 'immutable_datetime',
    ];

    public function link(): BelongsTo
    {
        return $this->belongsTo(ReferralLink::class, 'referral_link_id');
    }

    public function order(): HasOne
    {
        return $this->hasOne(JobOrder::class);
    }

    public function scopeInStatus(Builder $query, string $status): void
    {
        match ($status) {
            'available' => $query->where('status', 'rewarded')->where('expires_at', '>', now('UTC'))->doesntHave('order'),
            'expired' => $query->where('status', 'rewarded')->where('expires_at', '<=', now('UTC'))->doesntHave('order'),
            'redeemed' => $query->has('order'),
            default => $query->where('status', $status),
        };
    }

    public function scopeAvailableFor(Builder $query, Employer $company): void
    {
        $query->inStatus('available')->whereHas('link', fn ($q) => $q->where('employer_id', $company->id)->where('user_id', $company->user_id));
    }
}
