<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable(['candidate_profile_id'])]
final class SavedCandidate extends Model
{
    protected $hidden = ['note'];

    protected function casts(): array
    {
        return ['note' => 'encrypted', 'revision' => 'integer'];
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(CandidateProfile::class, 'candidate_profile_id');
    }

    public function shortlists(): BelongsToMany
    {
        return $this->belongsToMany(CandidateShortlist::class, 'candidate_shortlist_members');
    }

    #[Scope]
    protected function accessibleTo(Builder $query, User $viewer): void
    {
        $query->where('saved_candidates.user_id', $viewer->id)
            ->whereIn('candidate_profile_id', CandidateProfile::visibleTo($viewer)
                ->where('user_id', '!=', $viewer->id)->select('id'));
    }
}
