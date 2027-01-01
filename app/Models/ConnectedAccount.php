<?php

namespace App\Models;

use App\Enums\SocialProvider;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class ConnectedAccount extends Model
{
    protected $hidden = ['subject_hash', 'display_hint'];

    protected function casts(): array
    {
        return [
            'provider' => SocialProvider::class,
            'display_hint' => 'encrypted',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
