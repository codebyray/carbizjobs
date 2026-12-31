<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ListingImport extends Model
{
    public function employer(): BelongsTo
    {
        return $this->belongsTo(Employer::class);
    }

    public function listings(): HasMany
    {
        return $this->hasMany(JobListing::class);
    }

    #[Scope]
    protected function ownedBy(Builder $query, User $user): void
    {
        $query->where('user_id', $user->id)
            ->whereHas('employer', fn ($q) => $q->where('user_id', $user->id));
    }
}
