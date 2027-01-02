<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class MessageReport extends Model
{
    public const REASONS = [
        'scam' => 'Scam or request for money',
        'impersonation' => 'Company or recruiter impersonation',
        'sensitive' => 'Request for sensitive information',
        'harassment' => 'Harassment or threats',
        'retaliation' => 'Hiring feedback pressure or retaliation',
        'discrimination' => 'Discrimination',
        'privacy' => 'Misuse of personal information',
        'spam' => 'Spam or unwanted solicitation',
        'other' => 'Other concern',
    ];

    protected $hidden = ['evidence', 'details', 'review_note', 'lift_note'];

    protected function casts(): array
    {
        return [
            'evidence' => 'encrypted', 'details' => 'encrypted', 'review_note' => 'encrypted', 'lift_note' => 'encrypted',
            'sent_at' => 'datetime', 'reviewed_at' => 'datetime', 'restricted_until' => 'datetime', 'lifted_at' => 'datetime',
        ];
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function liftedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'lifted_by');
    }

    #[Scope]
    protected function reviewableBy(Builder $query, User $actor): void
    {
        // Staff cannot use moderation tools for either side of their own conversations.
        foreach (['sender_id', 'reporter_id'] as $field) {
            $query->where(fn ($q) => $q->whereNull($field)->orWhere($field, '!=', $actor->id));
        }
    }

    #[Scope]
    protected function paused(Builder $query): void
    {
        $query->whereNotNull('sender_id')->whereNull('lifted_at')->where('restricted_until', '>', now());
    }

    public function pausedNow(): bool
    {
        return $this->sender_id && ! $this->lifted_at && $this->restricted_until?->isFuture();
    }

    public function statusLabel(): string
    {
        return match ($this->resolution) {
            'dismissed' => 'Dismissed',
            'confirmed' => 'Confirmed',
            default => 'Open',
        };
    }
}
