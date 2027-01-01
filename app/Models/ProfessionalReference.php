<?php

namespace App\Models;

use App\Notifications\ReferenceLink;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

final class ProfessionalReference extends Model
{
    public const RELATIONSHIPS = [
        'supervisor' => 'Manager or supervisor', 'colleague' => 'Coworker',
        'teacher' => 'Instructor', 'mentor' => 'Mentor', 'client' => 'Client',
    ];

    public const INVITE_DAYS = 14;

    public const SHARE_DAYS = 30;

    public const LIMIT = 10;

    protected $attributes = ['status' => 'pending', 'invitations' => 0];

    protected $hidden = ['email', 'email_key', 'token_hash', 'statement', 'requested_for'];

    protected function casts(): array
    {
        return [
            'email' => 'encrypted', 'requested_for' => 'encrypted', 'statement' => 'encrypted:array',
            'invited_at' => 'datetime', 'expires_at' => 'datetime', 'consented_at' => 'datetime',
        ];
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(CandidateProfile::class, 'candidate_profile_id');
    }

    public function shares(): HasMany
    {
        return $this->hasMany(ProfessionalReferenceShare::class);
    }

    public function state(): string
    {
        return $this->status === 'pending' && $this->expires_at->isPast() ? 'expired' : $this->status;
    }

    #[Scope]
    protected function ownedBy(Builder $query, User $candidate): void
    {
        $query->whereHas('profile', fn ($p) => $p->where('user_id', $candidate->id));
    }

    // The initial link cannot withdraw a statement. Submission rotates it to a withdrawal-only link.
    #[Scope]
    protected function accessible(Builder $query, string $digest): void
    {
        $query->where('token_hash', $digest)->where(fn ($q) => $q->where('status', 'received')
            ->orWhere(fn ($pending) => $pending->where('status', 'pending')->where('expires_at', '>', now())
                ->whereHas('profile.user', fn ($owner) => $owner->activePortalMember('candidate', 'candidate.dashboard.view', 'profile.own.view')
                    ->whereNotIn('id', MessageReport::paused()->select('sender_id')))));
    }

    public function mailLink(): void
    {
        $token = Str::random(64);
        $this->token_hash = hash('sha256', $token);
        if ($this->status === 'pending') {
            $this->invited_at = now();
            $this->expires_at = now()->addDays(self::INVITE_DAYS);
            $this->invitations++;
        }
        $this->saveOrFail();
        Notification::route('mail', $this->email)->notify(new ReferenceLink($this->id, $token));
    }

    public function close(string $status): void
    {
        $this->shares()->delete();
        $this->status = $status;
        $this->token_hash = null;
        $this->statement = null;
        if ($status === 'removed') {
            $this->email = null;
            $this->requested_for = null;
        }
        $this->saveOrFail();
    }
}
