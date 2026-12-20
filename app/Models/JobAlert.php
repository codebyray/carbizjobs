<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['name', 'filters', 'frequency', 'is_enabled'])]
class JobAlert extends Model
{
    protected function casts(): array
    {
        return [
            'filters' => 'array',
            'is_enabled' => 'boolean',
            'last_checked_at' => 'datetime',
            'next_check_at' => 'datetime',
            'last_sent_at' => 'datetime',
        ];
    }

    public function startWindow(): void
    {
        $this->last_checked_at = now();
        $this->next_check_at = $this->is_enabled ? now()->addDays($this->frequency === 'daily' ? 1 : 7) : null;
    }

    #[Scope]
    protected function withPublicEmployer(Builder $query): void
    {
        $query->with(['employer' => fn ($company) => $company->has('publicOpenings')->withCount('publicOpenings')]);
    }

    public function employer(): BelongsTo
    {
        return $this->belongsTo(Employer::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
