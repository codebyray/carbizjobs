<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Hidden(['name'])]
final class EmployerShortlist extends Model
{
    protected function casts(): array
    {
        return ['name' => 'encrypted'];
    }

    public function entries(): BelongsToMany
    {
        return $this->belongsToMany(SavedEmployer::class, 'employer_shortlist_members');
    }
}
