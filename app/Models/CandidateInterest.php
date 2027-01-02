<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class CandidateInterest extends Model
{
    protected $hidden = ['introduction', 'owner_id', 'user_id', 'application_submission_id'];

    protected function casts(): array
    {
        return ['introduction' => 'encrypted:array', 'highlight_portfolio' => 'boolean'] +
            array_fill_keys(['community_at', 'reviewed_at', 'invited_at', 'withdrawn_at', 'closed_at'], 'datetime');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Employer::class, 'employer_id');
    }

    public function candidate(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(JobListing::class, 'job_listing_id');
    }

    public function invitedJob(): BelongsTo
    {
        return $this->belongsTo(JobListing::class, 'invited_job_id')->publiclyAttributed()->forHiring();
    }

    public static function accepting(User $candidate): Builder
    {
        return EmployerQuestion::accepting($candidate)->whereHas('user', fn ($owner) => $owner->activePortalMember('employer', 'jobs.own.view', 'applications.own.view'));
    }

    public static function recipient(User $candidate, Employer $company, ?JobListing $job): string
    {
        return hash('sha256', serialize([$candidate->id, $candidate->name, $company->id, $company->user_id,
            $company->name, $job?->id, $job?->title, $job?->published_at?->timestamp]));
    }

    // Check the original owner, current publication and both accounts on every read and delivery.
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->whereNull('withdrawn_at')->whereNull('closed_at')
            ->whereHas('company', fn ($company) => $company->publicCareers()
                ->whereColumn('employers.user_id', 'candidate_interests.owner_id')
                ->whereHas('user', fn ($user) => $user->activePortalMember('employer', 'employer.dashboard.view', 'jobs.own.view', 'applications.own.view')))
            ->whereHas('candidate', fn ($user) => $user->activePortalMember('candidate', 'candidate.dashboard.view', 'applications.own.view'))
            ->where(fn ($q) => $q->whereNull('job_listing_id')
                ->orWhereHas('job', fn ($job) => $job->publiclyAttributed()->forHiring()
                    ->whereColumn('job_listings.employer_id', 'candidate_interests.employer_id')
                    ->whereColumn('job_listings.published_at', 'candidate_interests.listing_published_at')))
            ->whereNotExists(ContactRequest::where('status', 'blocked')->whereColumn('sender_id', 'candidate_interests.owner_id')
                ->whereHas('profile', fn ($profile) => $profile->whereColumn('candidate_profiles.user_id', 'candidate_interests.user_id')))
            ->whereNotExists(EmployerQuestion::whereNotNull('blocked_by')->whereColumn('owner_id', 'candidate_interests.owner_id')
                ->whereColumn('candidate_id', 'candidate_interests.user_id'))
            ->whereNotExists(MessageReport::paused()->where(fn ($q) => $q->whereColumn('sender_id', 'candidate_interests.owner_id')
                ->orWhereColumn('sender_id', 'candidate_interests.user_id')));
    }

    #[Scope]
    protected function receivedBy(Builder $query, User $owner): void
    {
        $query->active()->where('owner_id', $owner->id);
    }

    #[Scope]
    protected function invited(Builder $query): void
    {
        $query->active()->where('invited_at', '>', now()->subDays(JobInvitation::VALID_DAYS))
            ->whereHas('invitedJob', fn ($job) => $job
                ->whereColumn('job_listings.employer_id', 'candidate_interests.employer_id')
                ->whereColumn('job_listings.published_at', 'candidate_interests.invited_publication')
                ->whereDoesntHave('submissions', fn ($s) => $s->whereColumn('application_submissions.user_id', 'candidate_interests.user_id')));
    }

    // Called in the Quick Apply transaction with the publication locked. One application
    // credits one introduction, preferring a live invitation to a listing introduction.
    public static function recordApplication(ApplicationSubmission $submission, JobListing $job): void
    {
        if ($job->is_confidential) {
            return;
        }

        $interest = self::query()->active()->where('user_id', $submission->user_id)->where('owner_id', $submission->owner_id)
            ->where('employer_id', $job->employer_id)->whereNull('application_submission_id')
            ->whereBetween('created_at', [$submission->created_at->copy()->startOfDay()->subDays(89), $submission->created_at])
            ->where(fn ($q) => $q->where(fn ($direct) => $direct->where('job_listing_id', $job->id)
                ->where('listing_published_at', $job->published_at)->whereNull('invited_at'))
                ->orWhere(fn ($invite) => $invite->where('invited_job_id', $job->id)->where('invited_publication', $job->published_at)
                    ->where('invited_at', '>', $submission->created_at->copy()->subDays(JobInvitation::VALID_DAYS))
                    ->where('invited_at', '<=', $submission->created_at)))
            ->orderByDesc('invited_at')->latest('id')->lockForUpdate()->first(['id']);

        if ($interest) {
            self::whereKey($interest)->toBase()->update(['application_submission_id' => $submission->id]);
        }
    }

    public function openings(): Builder
    {
        return JobListing::publiclyAttributed()->forHiring()->where('employer_id', $this->employer_id)
            ->when($this->job_listing_id, fn ($q) => $q->whereKey($this->job_listing_id))
            ->whereDoesntHave('submissions', fn ($s) => $s->where('user_id', $this->user_id));
    }

    public function invitationOptions(): Builder
    {
        return $this->openings()
            ->whereNotIn('id', JobInvitation::whereHas('profile', fn ($p) => $p->where('user_id', $this->user_id))->select('job_listing_id'))
            ->whereNotIn('id', self::where('user_id', $this->user_id)->whereNotNull('invited_job_id')->select('invited_job_id'));
    }

    public static function closeBetween(int $candidate, int $owner): void
    {
        self::where('user_id', $candidate)->where('owner_id', $owner)->whereNull('closed_at')
            ->whereNull('withdrawn_at')->update(self::clearAccess() + ['closed_at' => now()]);
    }

    public static function clearAccess(): array
    {
        return ['application_submission_id' => null, 'introduction' => null, 'community_at' => null, 'candidate_profile_id' => null, 'highlight_portfolio' => false];
    }

    public function label(): string
    {
        return match (true) {
            (bool) $this->withdrawn_at => 'Withdrawn',
            (bool) $this->closed_at => 'Closed',
            $this->invited_at && $this->invited_at->lte(now()->subDays(JobInvitation::VALID_DAYS)) => 'Invitation expired',
            (bool) $this->invited_at => 'Invited to apply',
            (bool) $this->reviewed_at => 'Reviewed',
            default => 'New',
        };
    }
}
