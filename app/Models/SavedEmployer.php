<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable(['employer_id'])]
#[Hidden(['note'])]
final class SavedEmployer extends Model
{
    protected function casts(): array
    {
        return ['note' => 'encrypted'];
    }

    public function employer(): BelongsTo
    {
        return $this->belongsTo(Employer::class);
    }

    public function shortlists(): BelongsToMany
    {
        return $this->belongsToMany(EmployerShortlist::class, 'employer_shortlist_members');
    }

    // Public pages only need the viewer's saved state for the visible companies.
    public static function savedIds(?User $viewer, array $companies): array
    {
        if (! $viewer?->hasVerifiedEmail() || ! $viewer->can(['candidate-portal', 'jobs.view', 'jobs.saved.view'])) {
            return [];
        }

        return $viewer->savedEmployers()->whereIn('employer_id', $companies)->pluck('employer_id')->all();
    }
}
