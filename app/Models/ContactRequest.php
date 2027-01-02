<?php

namespace App\Models;

use App\Enums\EmployerStatus;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

final class ContactRequest extends Model
{
    protected $attributes = ['status' => 'pending'];

    protected $hidden = ['introduction'];

    protected static function booted(): void
    {
        self::updated(function (self $contact) {
            if (! $contact->wasChanged('status') || ! in_array($contact->status, ['closed', 'blocked'], true)) {
                return;
            }

            // Blocking closes the sender's other company conversations in a bulk update.
            $closed = self::where('candidate_profile_id', $contact->candidate_profile_id)
                ->where('sender_id', $contact->sender_id)->whereIn('status', ['closed', 'blocked'])->select('id');
            ProfessionalReferenceShare::whereIn('contact_request_id', $closed)->delete();
            SkillEndorsement::whereIn('status', ['pending', 'endorsed'])->whereIn('contact_request_id', $closed)
                ->update(['status' => 'closed', 'visibility' => 'private']);
        });
    }

    protected function casts(): array
    {
        return ['introduction' => 'encrypted', 'responded_at' => 'datetime'];
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(CandidateProfile::class, 'candidate_profile_id');
    }

    public function recruiter(): BelongsTo
    {
        return $this->belongsTo(RecruiterProfile::class, 'recruiter_profile_id')->authorized();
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
    protected function preventsContact(Builder $query, User $sender, ?int $companyId = null): void
    {
        // Pending requests, blocks and cooldowns span the account. Acceptance is company-specific.
        $query->where('sender_id', $sender->id)->where(fn ($q) => $q
            ->whereIn('status', ['pending', 'blocked'])
            ->orWhere(fn ($recent) => $recent->whereIn('status', ['closed', 'declined'])
                ->where('responded_at', '>', now()->subDays(config('recruiting.cooldown_days'))))
            ->when($companyId, fn ($check) => $check->orWhere(fn ($accepted) => $accepted
                ->where('status', 'accepted')->where('employer_id', $companyId))));
    }

    public function messages(): HasMany
    {
        return $this->hasMany(PrivateMessage::class);
    }

    public function latestMessage(): HasOne
    {
        return $this->messages()->one()->latestOfMany();
    }

    // One thread per accepted introduction. Check both sides even for reads and queued mail.
    #[Scope]
    protected function conversationsFor(Builder $query, User $viewer): void
    {
        $query->activeConversation()
            ->where(fn ($q) => $q->where('sender_id', $viewer->id)->orWhereHas('profile', fn ($p) => $p->where('user_id', $viewer->id)));
    }

    #[Scope]
    protected function activeConversation(Builder $query): void
    {
        $query->where('status', 'accepted')
            ->whereHas('profile', fn ($p) => $p->sharingEnabled()->whereColumn('candidate_profiles.user_id', '!=', 'contact_requests.sender_id'))
            ->whereHas('company', fn ($company) => $company->whereColumn('employers.user_id', 'contact_requests.sender_id')->where('status', EmployerStatus::Active))
            ->whereHas('sender', fn ($sender) => $sender->activePortalMember('employer', 'employer.dashboard.view'));
    }

    #[Scope]
    protected function professionalConnection(Builder $query): void
    {
        $query->activeConversation()
            ->whereNotIn('sender_id', MessageReport::paused()->select('sender_id'))
            ->whereHas('profile', fn ($profile) => $profile->whereDoesntHave('moderation', fn ($q) => $q->whereNotNull('hidden_at'))
                ->whereNotIn('user_id', MessageReport::paused()->select('sender_id')));
    }

    #[Scope]
    protected function archivedFor(Builder $query, User $viewer, bool $archived): void
    {
        $query->where(fn ($q) => $q
            ->where(fn ($q) => $q->where('sender_id', $viewer->id)->where('employer_archived', $archived))
            ->orWhere(fn ($q) => $q->where('sender_id', '!=', $viewer->id)->where('candidate_archived', $archived)));
    }

    public function isEmployer(User $viewer): bool
    {
        return $this->sender_id === $viewer->id;
    }

    public function otherParticipant(User $viewer): User
    {
        return $this->isEmployer($viewer) ? $this->profile->user : $this->sender;
    }

    public function archiveColumn(User $viewer): string
    {
        return $this->sender_id === $viewer->id ? 'employer_archived' : 'candidate_archived';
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
