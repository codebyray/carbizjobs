<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

final class CandidateShortlist extends Model
{
    public function entries(): BelongsToMany
    {
        return $this->belongsToMany(SavedCandidate::class, 'candidate_shortlist_members');
    }
}
