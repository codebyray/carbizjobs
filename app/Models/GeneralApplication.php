<?php

namespace App\Models;

use App\Enums\EmployerStatus;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class GeneralApplication extends Model
{
    protected $hidden = ['applicant', 'owner_id'];

    protected function casts(): array
    {
        return [
            'applicant' => 'encrypted:array', 'withdrawn' => 'boolean',
            'consented_at' => 'datetime', 'community_at' => 'datetime', 'left_at' => 'datetime',
            'reviewed_at' => 'datetime', 'closed_at' => 'datetime',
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
        return $this->belongsTo(User::class, 'user_id');
    }

    public static function recipient(Employer $company, User $candidate): string
    {
        return hash('sha256', serialize([$company->id, $company->user_id, $company->name, $candidate->id, $candidate->name, $candidate->email]));
    }

    public static function accepting(?User $candidate): Builder
    {
        $companies = Employer::publicCareers()->where('accept_general_applications', true)
            ->whereHas('user', fn ($owner) => $owner->activePortalMember('employer', 'employer.dashboard.view', 'jobs.own.view', 'applications.own.view'));
        if (! $candidate) {
            return $companies;
        }

        return $companies->where('user_id', '!=', $candidate->id)
            ->whereNotExists(ContactRequest::whereColumn('sender_id', 'employers.user_id')->where('status', 'blocked')
                ->whereHas('profile', fn ($profile) => $profile->where('user_id', $candidate->id)))
            ->whereNotExists(MessageReport::paused()->where(fn ($q) => $q->whereColumn('sender_id', 'employers.user_id')->orWhere('sender_id', $candidate->id)));
    }

    // Pausing intake does not revoke existing applications. A new owner never inherits them.
    #[Scope]
    protected function receivedBy(Builder $query, User $viewer): void
    {
        $query->where('owner_id', $viewer->id)->whereNull('closed_at')
            ->whereHas('company', fn ($company) => $company->where('user_id', $viewer->id)->where('status', EmployerStatus::Active))
            ->whereHas('candidate', fn ($user) => $user->activePortalMember('candidate', 'candidate.dashboard.view', 'applications.own.view'))
            ->whereNotExists(ContactRequest::where('sender_id', $viewer->id)->where('status', 'blocked')
                ->whereHas('profile', fn ($profile) => $profile->whereColumn('candidate_profiles.user_id', 'general_applications.user_id')))
            ->whereNotExists(MessageReport::paused()->where(fn ($q) => $q->where('sender_id', $viewer->id)->orWhereColumn('sender_id', 'general_applications.user_id')));
    }

    #[Scope]
    protected function community(Builder $query): void
    {
        $query->whereNotNull('community_at')->whereNull('left_at')->whereNull('closed_at');
    }

    public function isMember(): bool
    {
        return $this->community_at && ! $this->left_at && ! $this->closed_at;
    }

    public function statusLabel(): string
    {
        return match (true) {
            $this->withdrawn => 'Withdrawn',
            (bool) $this->closed_at => 'Closed',
            (bool) $this->reviewed_at => 'Reviewed',
            default => 'Submitted',
        };
    }

    // The selection key binds access to the exact document the candidate chose.
    public function sharedResume(): ?CandidateResume
    {
        $selection = $this->applicant['resume'] ?? null;
        if (! $selection || $this->closed_at) {
            return null;
        }
        $resume = CandidateResume::where('user_id', $this->user_id)->find($selection['id']);

        return $resume && hash_equals($selection['key'], $resume->selectionKey()) ? $resume : null;
    }
}
