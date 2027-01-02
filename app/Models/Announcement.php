<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

final class Announcement extends Model
{
    public const AUDIENCES = ['all' => 'All employers and candidates', 'employer' => 'Employers only', 'candidate' => 'Candidates only'];

    public const SEVERITIES = ['info' => 'Information', 'success' => 'Good news', 'warning' => 'Warning', 'urgent' => 'Urgent'];

    public const STATUSES = ['live' => 'Live', 'scheduled' => 'Scheduled', 'inactive' => 'Unpublished', 'expired' => 'Expired'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'enabled' => 'boolean', 'revision' => 'integer'];
    }

    public function readers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'announcement_reads')->withPivot('read_at');
    }

    public function status(): string
    {
        return match (true) {
            ! $this->enabled => 'inactive',
            $this->starts_at?->isFuture() => 'scheduled',
            $this->ends_at && $this->ends_at->lte(now()) => 'expired',
            default => 'live',
        };
    }

    #[Scope]
    protected function inStatus(Builder $query, string $status): void
    {
        $now = now();
        $query->where('enabled', $status !== 'inactive');
        match ($status) {
            'scheduled' => $query->where('starts_at', '>', $now),
            'expired' => $query->where('ends_at', '<=', $now),
            'live' => $query->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
                ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', $now)),
            'inactive' => null,
        };
    }

    #[Scope]
    protected function visibleTo(Builder $query, User $user): void
    {
        $audiences = ['all'];
        if ($user->can('candidate-portal')) {
            $audiences[] = 'candidate';
        }
        if ($user->can('employer-portal')) {
            $audiences[] = 'employer';
        }

        $query->inStatus('live')->whereIn('audience', count($audiences) > 1 && $user->hasVerifiedEmail() ? $audiences : []);
    }

    #[Scope]
    protected function unreadFor(Builder $query, User $user): void
    {
        $query->whereDoesntHave('readers', fn ($readers) => $readers->whereKey($user->id));
    }

    #[Scope]
    protected function prioritized(Builder $query): void
    {
        $query->orderByRaw("case severity when 'urgent' then 0 when 'warning' then 1 else 2 end")
            ->orderByRaw('coalesce(starts_at, created_at) desc')->latest('id');
    }
}
