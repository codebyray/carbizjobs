<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

// Board copy is written separately by staff. Ticket subjects and messages stay private.
final class FeatureIdea extends Model
{
    public const STAGES = [
        'review' => 'Under review', 'planned' => 'Planned', 'building' => 'In progress',
        'shipped' => 'Released', 'declined' => 'Not planned',
    ];

    protected function casts(): array
    {
        return ['published' => 'boolean', 'revision' => 'integer'];
    }

    public function acceptingVotes(): bool
    {
        return $this->published && ! in_array($this->stage, ['shipped', 'declined'], true);
    }

    public function voters(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'feature_votes');
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(SupportTicket::class);
    }
}
