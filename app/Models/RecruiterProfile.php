<?php

namespace App\Models;

use App\Enums\EmployerStatus;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

final class RecruiterProfile extends Model
{
    protected function casts(): array
    {
        return ['approved_at' => 'immutable_datetime'];
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(HiringMember::class, 'hiring_member_id');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Employer::class, 'employer_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    // A profile describes a single affiliation. It never grants access to an inbox or applicant.
    #[Scope]
    protected function eligible(Builder $query): void
    {
        $query->whereHas('company', fn ($q) => $q->where('status', EmployerStatus::Active)
            ->whereColumn('employers.user_id', 'recruiter_profiles.owner_id')
            ->whereHas('user', fn ($q) => $q->activePortalMember('employer', ...HiringMember::PERMISSIONS)))
            ->whereHas('user', fn ($q) => $q->whereColumn('users.name', 'recruiter_profiles.name'))
            ->where(fn ($q) => $q->where(fn ($owner) => $owner->whereNull('hiring_member_id')->whereColumn('owner_id', 'user_id'))
                ->orWhereHas('member', fn ($seat) => $seat->recruiters()
                    ->whereColumn('hiring_members.employer_id', 'recruiter_profiles.employer_id')
                    ->whereColumn('hiring_members.owner_id', 'recruiter_profiles.owner_id')
                    ->whereColumn('hiring_members.user_id', 'recruiter_profiles.user_id')));
    }

    #[Scope]
    protected function authorized(Builder $query): void
    {
        $query->whereNotNull('approved_at')->eligible()
            ->whereNotIn('user_id', MessageReport::paused()->select('sender_id'));
    }

    #[Scope]
    protected function forRecipient(Builder $query, int $candidate): void
    {
        $query->where('user_id', '!=', $candidate)
            ->whereNotIn('user_id', ContactRequest::where('status', 'blocked')->whereNotNull('sender_id')
                ->whereHas('profile', fn ($p) => $p->where('user_id', $candidate))->select('sender_id'));
    }

    public static function selectedId(Employer $company, int $candidate, ?int $id): ?int
    {
        if ($id === null) {
            return null;
        }
        if (! $company->authorizedRecruiters()->forRecipient($candidate)->whereKey($id)->lockForUpdate()->first()) {
            throw ValidationException::withMessages(['recruiter_profile_id' => 'Choose a currently authorized recruiter at this company.']);
        }

        return $id;
    }
}
