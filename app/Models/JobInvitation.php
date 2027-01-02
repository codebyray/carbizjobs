<?php

namespace App\Models;

use App\Enums\EmployerStatus;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class JobInvitation extends Model
{
    public const VALID_DAYS = 14;

    public const PERMISSIONS = ['jobs.own.view', 'applications.own.view', 'applications.own.update'];

    protected $attributes = ['status' => 'pending'];

    protected $hidden = ['message'];

    protected function casts(): array
    {
        return ['message' => 'encrypted', 'valid_until' => 'datetime', 'responded_at' => 'datetime'];
    }

    public function submission(): BelongsTo
    {
        return $this->belongsTo(ApplicationSubmission::class, 'application_submission_id');
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(CandidateProfile::class, 'candidate_profile_id');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Employer::class, 'employer_id');
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(JobListing::class, 'job_listing_id');
    }

    public function recruiter(): BelongsTo
    {
        return $this->belongsTo(RecruiterProfile::class, 'recruiter_profile_id')->authorized();
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    public static function prospects(User $owner): Builder
    {
        return CandidateProfile::visibleTo($owner)->where('discoverable', true)->contactableBy($owner, true);
    }

    public static function targets(?User $viewer, array $ids, ?JobListing $job = null): array
    {
        if (! $ids || ! $viewer?->can(['employer-portal', ...self::PERMISSIONS]) || ! PlatformSetting::option('candidate_directory')
            || ! CandidateProfile::approvedEmployer($viewer) || ($job && ($job->is_confidential || $job->previewOnly()))) {
            return [];
        }

        return self::prospects($viewer)->whereKey($ids)
            ->when($job, fn ($query) => $query
                ->whereDoesntHave('jobInvitations', fn ($invites) => $invites->where('job_listing_id', $job->id))
                ->whereNotIn('user_id', $job->submissions()->whereNotNull('user_id')->select('user_id')))
            ->pluck('id')->all();
    }

    public static function openings(User $owner, CandidateProfile $profile): Builder
    {
        return JobListing::publiclyAttributed()->forHiring()
            ->whereHas('employer', fn ($company) => $company->where('user_id', $owner->id))
            ->whereDoesntHave('submissions', fn ($entries) => $entries->where('user_id', $profile->user_id))
            ->whereNotIn('id', CandidateInterest::where('user_id', $profile->user_id)->whereNotNull('invited_job_id')->select('invited_job_id'))
            ->whereNotIn('id', self::where('candidate_profile_id', $profile->id)->select('job_listing_id'));
    }

    public static function forPosition(User $viewer, int $candidate, int $job): Builder
    {
        return self::query()->sentBy($viewer)->where('job_listing_id', $job)
            ->whereHas('profile', fn ($profile) => $profile->where('user_id', $candidate));
    }

    #[Scope]
    protected function sentBy(Builder $query, User $sender): void
    {
        $query->where('sender_id', $sender->id)
            ->whereHas('company', fn ($company) => $company->where('user_id', $sender->id)->where('status', EmployerStatus::Active))
            ->whereHas('profile', fn ($profile) => $profile->shared()->where('discoverable', true)
                ->whereDoesntHave('contactRequests', fn ($contacts) => $contacts->where('sender_id', $sender->id)->where('status', 'blocked')));
    }

    #[Scope]
    protected function receivedBy(Builder $query, User $recipient): void
    {
        $query->whereHas('profile', fn ($profile) => $profile->where('user_id', $recipient->id));
    }

    #[Scope]
    protected function currentListing(Builder $query): void
    {
        $query->where('valid_until', '>', now())
            ->whereHas('job', fn ($job) => $job->publiclyAttributed()->forHiring()
                ->whereColumn('job_listings.employer_id', 'job_invitations.employer_id')
                ->whereColumn('job_listings.published_at', 'job_invitations.listing_published_at')
                ->whereHas('employer', fn ($company) => $company->whereColumn('employers.user_id', 'job_invitations.sender_id')));
    }

    #[Scope]
    protected function actionable(Builder $query): void
    {
        $query->currentListing()->whereNull('application_submission_id')->whereIn('status', ['pending', 'accepted'])
            ->whereHas('sender', fn ($user) => $user->activePortalMember('employer', 'employer.dashboard.view', ...self::PERMISSIONS)
                ->whereNotIn('users.id', MessageReport::paused()->select('sender_id')))
            ->whereHas('profile', fn ($profile) => $profile->shared()->where('discoverable', true)->where('accepts_contact', true)
                ->whereDoesntHave('contactRequests', fn ($contacts) => $contacts->whereColumn('contact_requests.sender_id', 'job_invitations.sender_id')
                    ->where('status', 'blocked')));
    }

    #[Scope]
    protected function preventsContact(Builder $query, User $sender): void
    {
        $query->where('sender_id', $sender->id)->where(fn ($q) => $q
            ->where(fn ($pending) => $pending->where('status', 'pending')->whereNull('application_submission_id')->currentListing())
            ->orWhere(fn ($recent) => $recent->whereIn('status', ['declined', 'closed'])
                ->where('responded_at', '>', now()->subDays(config('recruiting.cooldown_days')))));
    }
}
