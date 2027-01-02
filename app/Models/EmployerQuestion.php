<?php

namespace App\Models;

use App\Enums\EmployerStatus;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

final class EmployerQuestion extends Model
{
    public const TOPICS = [
        'pay' => 'Pay and guaranteed hours',
        'schedule' => 'Schedule and shifts',
        'equipment' => 'Tools and equipment',
        'culture' => 'Workplace culture',
        'training' => 'Training and advancement',
        'other' => 'Other question',
    ];

    protected $hidden = ['candidate_id', 'shared_name', 'blocked_by'];

    protected function casts(): array
    {
        return [
            'shared_name' => 'encrypted', 'answered_at' => 'datetime',
            'first_answered_at' => 'datetime', 'closed_at' => 'datetime',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Employer::class, 'employer_id');
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function candidate(): BelongsTo
    {
        return $this->belongsTo(User::class, 'candidate_id');
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(JobListing::class, 'job_listing_id')->publiclyAttributed()->forHiring();
    }

    public function messages(): HasMany
    {
        return $this->hasMany(PrivateMessage::class);
    }

    public function latestMessage(): HasOne
    {
        return $this->messages()->one()->latestOfMany();
    }

    public static function accepting(User $candidate): Builder
    {
        return Employer::publicCareers()->where('user_id', '!=', $candidate->id)
            ->whereHas('user', fn ($q) => $q->activePortalMember('employer', 'employer.dashboard.view'))
            ->whereNotExists(ContactRequest::receivedBy($candidate)->where('status', 'blocked')->whereColumn('sender_id', 'employers.user_id'))
            ->whereNotExists(self::where('candidate_id', $candidate->id)->whereColumn('owner_id', 'employers.user_id')->whereNotNull('blocked_by'))
            ->whereNotExists(MessageReport::paused()->where(fn ($q) => $q->whereColumn('sender_id', 'employers.user_id')->orWhere('sender_id', $candidate->id)));
    }

    // A question never grants contact, directory or recruiting access. New owners cannot inherit it.
    #[Scope]
    protected function conversationsFor(Builder $query, User $viewer): void
    {
        $query->whereNull('closed_at')
            ->where(fn ($q) => $q->where('owner_id', $viewer->id)->orWhere('candidate_id', $viewer->id))
            ->whereHas('company', fn ($q) => $q->where('status', EmployerStatus::Active)->whereColumn('user_id', 'employer_questions.owner_id'))
            ->whereHas('owner', fn ($q) => $q->activePortalMember('employer', 'employer.dashboard.view'))
            ->whereHas('candidate', fn ($q) => $q->activePortalMember('candidate', 'candidate.dashboard.view', 'profile.own.view'))
            ->whereNotExists(ContactRequest::where('status', 'blocked')->whereColumn('sender_id', 'employer_questions.owner_id')
                ->whereHas('profile', fn ($q) => $q->whereColumn('user_id', 'employer_questions.candidate_id')));
    }

    #[Scope]
    protected function archivedFor(Builder $query, User $viewer, bool $archived): void
    {
        $query->where(fn ($q) => $q
            ->where(fn ($q) => $q->where('owner_id', $viewer->id)->where('employer_archived', $archived))
            ->orWhere(fn ($q) => $q->where('candidate_id', $viewer->id)->where('candidate_archived', $archived)));
    }

    public function isEmployer(User $viewer): bool
    {
        return $this->owner_id === $viewer->id;
    }

    public function otherParticipant(User $viewer): User
    {
        return $this->isEmployer($viewer) ? $this->candidate : $this->owner;
    }

    public function archiveColumn(User $viewer): string
    {
        return $this->owner_id === $viewer->id ? 'employer_archived' : 'candidate_archived';
    }

    public function label(): string
    {
        return self::TOPICS[$this->topic];
    }

    public function candidateLabel(): string
    {
        return $this->shared_name ?? 'Private candidate';
    }

    public function statusLabel(): string
    {
        return $this->answered_at ? 'Answered' : ($this->first_answered_at ? 'Follow-up pending' : 'Awaiting reply');
    }
}
