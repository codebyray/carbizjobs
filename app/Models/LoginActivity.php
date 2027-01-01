<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class LoginActivity extends Model
{
    public $timestamps = false;

    protected $hidden = ['ip'];

    public const OUTCOMES = [
        'google' => 'Signed in with Google', 'linkedin' => 'Signed in with LinkedIn', 'facebook' => 'Signed in with Facebook',
        'login' => 'Signed in', 'two-factor' => 'Signed in with 2FA',
        'remembered' => 'Remembered sign-in', 'existing' => 'Existing session',
        'failed' => 'Password failed', 'challenge-failed' => '2FA failed',
    ];

    protected function casts(): array
    {
        return ['ip' => 'encrypted', 'created_at' => 'datetime', 'last_active_at' => 'datetime', 'ended_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function activeFor(User $user): Builder
    {
        return self::where('user_id', $user->id)->where('version', (int) $user->moderation_version)
            ->whereNull('ended_at')->where('last_active_at', '>', now()->subMinutes(config('session.lifetime')));
    }

    public static function pruneHistory(): void
    {
        self::whereNull('ended_at')->where('last_active_at', '<=', now()->subMinutes(config('session.lifetime')))
            ->update(['ended_at' => now(), 'end_reason' => 'Expired']);
        self::where('created_at', '<', now()->subDays(90))
            ->where(fn ($q) => $q->whereNull('last_active_at')->orWhereNotNull('ended_at'))->delete();
    }
}
