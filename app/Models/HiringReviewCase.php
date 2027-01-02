<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class HiringReviewCase extends Model
{
    public const REPORTS = [
        'retaliation' => 'Retaliation or threats',
        'pressure' => 'Pressure or incentives to change a rating',
        'privacy' => 'Identifying a candidate',
        'manipulation' => 'Fake or coordinated ratings',
        'response' => 'Abusive employer response',
    ];

    public const DISPUTES = [
        'accuracy' => 'Incorrect or manipulated ratings',
        'placement' => 'Ratings belong to another company',
        'moderation' => 'A ratings hold or response decision',
    ];

    public const OUTCOMES = [
        'dismiss' => 'No violation found',
        'uphold' => 'Concern confirmed',
        'hold' => 'Put ratings on hold',
        'remove' => 'Remove public response',
        'restore' => 'Lift ratings hold',
    ];

    protected $hidden = ['requester_id', 'reviewer_id', 'owner_id', 'history', 'evidence'];

    protected $attributes = ['status' => 'open', 'version' => 1, 'appealed' => false];

    protected function casts(): array
    {
        return ['history' => 'encrypted:array', 'evidence' => 'encrypted:array', 'appealed' => 'boolean', 'version' => 'integer'];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Employer::class, 'employer_id');
    }

    public function dispute(): bool
    {
        return isset(self::DISPUTES[$this->reason]);
    }

    public function label(): string
    {
        return (self::REPORTS + self::DISPUTES)[$this->reason];
    }

    #[Scope]
    protected function reviewableBy(Builder $query, User $staff): void
    {
        $query->where(fn ($q) => $q->whereNull('requester_id')->orWhere('requester_id', '!=', $staff->id))
            ->where(fn ($q) => $q->whereNull('owner_id')->orWhere('owner_id', '!=', $staff->id))
            ->where(fn ($q) => $q->where('status', '!=', 'open')->orWhereNull('reviewer_id')->orWhere('reviewer_id', '!=', $staff->id))
            ->whereDoesntHave('company', fn ($q) => $q->withTrashed()->where('user_id', $staff->id))
            ->whereNotIn('employer_id', HiringMember::where('user_id', $staff->id)->whereNotNull('accepted_at')->select('employer_id'));
    }

    public function record(string $event, string $text): void
    {
        $this->history = [...($this->history ?? []), ['event' => $event, 'text' => $text, 'date' => now('UTC')->toDateString()]];
        if ($this->exists) {
            $this->version++;
        }
        $this->saveOrFail();
    }

    // Never apply an action to a different company, replacement reply or updated summary.
    public function outcomes(?EmployerReputation $profile): array
    {
        $actions = ['dismiss', 'uphold'];
        if ($profile && $profile->business_name === $this->business_name && $profile->owner_id === $this->owner_id) {
            if ($profile->on_hold && $this->dispute() && ($this->evidence['held'] ?? null) === $profile->responseToken()) {
                $actions[] = 'restore';
            } elseif (! $profile->on_hold && $profile->published && $profile->published == ($this->evidence['ratings'] ?? null)) {
                $actions[] = 'hold';
                if ($profile->published_response && $profile->published_response == ($this->evidence['response'] ?? null)) {
                    $actions[] = 'remove';
                }
            }
        }

        return array_intersect_key(self::OUTCOMES, array_flip($actions));
    }
}
