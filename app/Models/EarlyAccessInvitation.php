<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class EarlyAccessInvitation extends Model
{
    public const ROLES = ['candidate', 'employer'];

    public const STATUSES = ['pending', 'invited', 'accepted', 'expired', 'declined', 'revoked', 'closed'];

    public const SESSION = 'early_access_grant';

    public const INVALID = 'This invitation is no longer available. Please request a new invitation.';

    protected $fillable = ['email', 'role', 'referral_link_id', 'marketing_visit_id'];

    protected $hidden = ['token_hash'];

    protected $casts = ['invited_at' => 'datetime', 'expires_at' => 'datetime', 'uses' => 'integer', 'max_uses' => 'integer'];

    public function scopeInStatus(Builder $query, string $status): void
    {
        if (in_array($status, ['invited', 'expired'], true)) {
            $query->where('status', 'invited')->where('expires_at', $status === 'expired' ? '<=' : '>', now());
        } else {
            $query->where('status', $status);
        }
    }

    public function state(): string
    {
        return $this->status === 'invited' && $this->expires_at->lte(now()) ? 'expired' : $this->status;
    }

    public function available(): bool
    {
        return $this->state() === 'invited' && $this->uses < $this->max_uses;
    }

    public static function grant(?string $digest, bool $lock = false): ?self
    {
        if (! $digest) {
            return null;
        }

        $invite = self::where('token_hash', $digest)->when($lock, fn ($query) => $query->lockForUpdate())->first();

        return $invite?->available() ? $invite : null;
    }

    public function issue(int $days, int $limit = 1): string
    {
        $token = Str::random(64);
        $this->token_hash = hash('sha256', $token);
        $this->max_uses = $this->email ? 1 : $limit;
        $this->status = 'invited';
        $this->invited_at = now();
        $this->expires_at = $this->invited_at->copy()->addDays($days);
        $this->saveOrFail();

        return $token;
    }

    public function close(string $status): void
    {
        $this->token_hash = null;
        $this->status = $status;
        $this->saveOrFail();
    }

    // Called inside the registration transaction. Following a link never spends a use.
    public static function forRegistration(string $role, string $email, ?string $grant, ?int $invitationId): ?self
    {
        $mode = PlatformSetting::registrationMode($role);
        if ($mode === 'paused') {
            throw ValidationException::withMessages(['role' => 'Registration is paused for this account type.']);
        }

        if ($mode === 'open' && ! $grant && ! $invitationId) {
            return null;
        }

        $invite = self::grant($grant, lock: true);
        if (! $invite || ($invitationId && $invite->id !== $invitationId)
            || $invite->role !== $role || ($invite->email && $invite->email !== $email)) {
            throw ValidationException::withMessages(['role' => 'A valid invitation for this account type and email is required.']);
        }

        return $invite;
    }

    public function redeem(): void
    {
        $this->uses++;
        if ($this->uses >= $this->max_uses) {
            $this->close('accepted');
        } else {
            $this->saveOrFail();
        }
    }
}
