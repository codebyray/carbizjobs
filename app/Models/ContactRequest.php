<?php

namespace App\Models;

use App\Enums\EmployerStatus;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class ContactRequest extends Model
{
    protected $attributes = ['status' => 'pending'];

    protected $hidden = ['introduction'];

    protected function casts(): array
    {
        return ['introduction' => 'encrypted', 'responded_at' => 'datetime'];
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(CandidateProfile::class, 'candidate_profile_id');
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Employer::class, 'employer_id');
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(JobListing::class, 'job_listing_id')->publiclyAttributed();
    }

    #[Scope]
    protected function receivedBy(Builder $query, User $candidate): void
    {
        $query->whereHas('profile', fn ($p) => $p->where('user_id', $candidate->id));
    }

    #[Scope]
    protected function sentBy(Builder $query, User $sender): void
    {
        $query->where('sender_id', $sender->id)
            ->whereHas('company', fn ($company) => $company->where('user_id', $sender->id)->where('status', EmployerStatus::Active))
            ->whereIn('candidate_profile_id', CandidateProfile::visibleTo($sender)->select('id'));
    }

    #[Scope]
    protected function preventsContact(Builder $query, User $sender): void
    {
        $query->where('sender_id', $sender->id)->where(fn ($q) => $q
            ->whereIn('status', ['pending', 'accepted', 'blocked'])
            ->orWhere('responded_at', '>', now()->subDays(config('recruiting.cooldown_days'))));
    }

    public function senderEligible(): bool
    {
        return $this->company?->status === EmployerStatus::Active && $this->company->user_id === $this->sender_id
            && $this->sender?->hasVerifiedEmail() && $this->sender->can('employer-portal');
    }

    public function canAccept(): bool
    {
        return $this->status === 'pending' && $this->senderEligible() &&
            CandidateProfile::visibleTo($this->sender)->whereKey($this->candidate_profile_id)->where('accepts_contact', true)->exists();
    }

    public function label(bool $incoming): string
    {
        return match ($this->status) {
            'blocked' => $incoming ? 'Blocked' : 'Closed',
            'declined' => $incoming ? 'Declined' : 'Closed',
            default => ucfirst($this->status),
        };
    }
}
