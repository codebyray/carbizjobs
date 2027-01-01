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
            'staff' => 'boolean',
            'display_hint' => 'encrypted',
        ];
    }

    public function permitsLogin(User $user): bool
    {
        return $user->can('social-sign-in') && $this->user_id === $user->id
            && $this->staff === $user->usesStaffSignIn()
            && $this->provider->available('login', $this->staff);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
