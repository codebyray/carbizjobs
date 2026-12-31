<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

final class OfferComparisonItem extends Model
{
    public const LIMIT = 3;

    protected $hidden = ['details'];

    protected function casts(): array
    {
        return ['details' => 'encrypted:array', 'revision' => 'integer'];
    }

    #[Scope]
    protected function ownedBy(Builder $query, User $candidate): void
    {
        $query->where('user_id', $candidate->id);
    }
}
