<?php

namespace App\Models;

use App\Enums\ApplicationTemplate;
use App\Enums\EmployerStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

final class ApplicationSubmission extends Model
{
    protected $hidden = ['applicant', 'owner_id', 'private_materials'];

    protected function casts(): array
    {
        return [
            'share_with_recruiter' => 'boolean', 'applicant' => 'encrypted:array', 'private_materials' => 'encrypted:array',
            'hired_at' => 'immutable_datetime', 'reviewed_at' => 'datetime', 'withdrawn_at' => 'datetime',
            'invited_at' => 'datetime', 'invitation' => ApplicationTemplate::class,
            'replied_at' => 'datetime', 'rejected_at' => 'datetime',
        ];
    }

    public function portfolioProjects(): BelongsToMany
    {
        return $this->belongsToMany(PortfolioProject::class, 'application_portfolio_projects');
    }

    public function candidate(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(JobListing::class, 'job_listing_id');
    }

    public function communications(): HasMany
    {
        return $this->hasMany(ApplicationCommunication::class);
    }

    public function latestCommunication(): HasOne
    {
        return $this->hasOne(ApplicationCommunication::class)->latestOfMany();
    }

    public function latestInterview(): HasOne
    {
        return $this->hasOne(Interview::class)->latestOfMany();
    }

    public static function candidateHistory(User $candidate): Builder
    {
        return self::where('user_id', $candidate->id)->withVisibleInterview($candidate)
            ->with(['latestCommunication' => fn ($q) => $q->select(['application_communications.id', 'application_communications.application_submission_id', 'kind', 'answered_at'])])
            ->select(['id', 'job_title', 'company_name', 'created_at', 'reviewed_at', 'withdrawn_at', 'invited_at', 'interview_reply', 'rejected_at', 'hired_at'])->latest('id');
    }

    #[Scope]
    protected function withVisibleInterview(Builder $query, User $viewer): void
    {
        $query->with(['latestInterview' => fn ($meeting) => $meeting->visibleTo($viewer)]);
    }

    #[Scope]
    protected function interviewEligible(Builder $query): void
    {
        $query->contactable()->whereNull('rejected_at')->whereNotNull('invited_at')
            ->whereNotNull('replied_at')->where('interview_reply', 'interested')
            ->whereColumn('application_submissions.user_id', '!=', 'application_submissions.owner_id');
    }

    public function interviewFormat(): string
    {
        return match ($this->invitation) {
            ApplicationTemplate::InPerson => 'onsite',
            ApplicationTemplate::Phone => 'phone',
            ApplicationTemplate::Video => 'video',
        };
    }

    public function pipelineEntry(): HasOne
    {
        return $this->hasOne(PipelineEntry::class);
    }

    // A team seat alone never grants access to a submission.
    #[Scope]
    protected function readableByEmployer(Builder $query, User $viewer): void
    {
        $query->where(function ($access) use ($viewer) {
            $access->where(fn ($owned) => $owned->receivedBy($viewer));
            if ($viewer->can('applications.own.update')) {
                $access->orWhere(fn ($shared) => $shared
                    ->where('share_with_recruiter', true)->whereNull('withdrawn_at')
                    ->where('application_submissions.user_id', '!=', $viewer->id)
                    ->whereHas('pipelineEntry', fn ($card) => $card
                        ->whereColumn('pipeline_entries.user_id', 'application_submissions.owner_id')
                        ->whereColumn('pipeline_entries.job_listing_id', 'application_submissions.job_listing_id')
                        ->where('assigned_to', $viewer->id)
                        ->whereHas('listing', fn ($job) => $job->whereColumn('job_listings.employer_id', 'pipeline_entries.employer_id'))
                        ->whereHas('company', fn ($company) => $company->hiringFor($viewer, true)
                            ->whereColumn('employers.user_id', 'pipeline_entries.user_id'))));
            }
        });
    }

    public function status(): string
    {
        return match (true) {
            (bool) $this->withdrawn_at => 'Withdrawn',
            (bool) $this->hired_at => 'Hired',
            (bool) $this->rejected_at => 'Not selected',
            $this->interview_reply === 'interested' => 'Interested in interview',
            $this->interview_reply === 'declined' => 'Interview declined',
            (bool) $this->invited_at => 'Interview invitation',
            (bool) $this->reviewed_at => 'Reviewed',
            default => 'Submitted',
        };
    }

    // Shared by distribution and engagement reports. Repeated interview rounds count once.
    #[Scope]
    protected function withHiringOutcomes(Builder $query, Employer $company, CarbonImmutable $end): void
    {
        $interview = Interview::completed()->whereColumn('application_submission_id', 'application_submissions.id')
            ->whereColumn('interviews.job_listing_id', 'application_submissions.job_listing_id')
            ->whereColumn('active_until', '>=', 'application_submissions.created_at')->where('active_until', '<=', $end);
        $hire = JobOffer::whereColumn('application_submission_id', 'application_submissions.id')
            ->whereColumn('job_offers.job_listing_id', 'application_submissions.job_listing_id')
            ->whereColumn('candidate_id', 'application_submissions.user_id')
            ->where('job_offers.owner_id', $company->user_id)->where('employer_id', $company->id)
            ->whereNull('superseded_at')->where('status', 'accepted')
            ->whereColumn('job_offers.hired_at', '>=', 'application_submissions.created_at')->where('job_offers.hired_at', '<=', $end);

        $query
            ->selectSub($interview->select('id')->limit(1), 'completed_round')
            ->selectSub($hire->select('id')->limit(1), 'placement');
    }

    // Both parties must still be eligible, even when acting on a previous invitation.
    #[Scope]
    protected function contactable(Builder $query): void
    {
        $query->whereNull('withdrawn_at')
            ->whereHas('listing.employer', fn ($company) => $company
                ->whereColumn('employers.user_id', 'application_submissions.owner_id')
                ->where('status', EmployerStatus::Active))
            ->whereHas('owner', fn ($owner) => $owner->activePortalMember('employer',
                'employer.dashboard.view', 'jobs.own.view', 'applications.own.view'))
            ->whereHas('candidate', fn ($candidate) => $candidate->activePortalMember('candidate',
                'candidate.dashboard.view', 'applications.own.view'))
            ->whereNotExists(ContactRequest::whereColumn('sender_id', 'application_submissions.owner_id')
                ->where('status', 'blocked')->whereHas('profile', fn ($profile) => $profile
                ->whereColumn('candidate_profiles.user_id', 'application_submissions.user_id')))
            ->whereNotExists(MessageReport::paused()->where(fn ($report) => $report
                ->whereColumn('sender_id', 'application_submissions.owner_id')
                ->orWhereColumn('sender_id', 'application_submissions.user_id')));
    }

    // Changing a company's ownership must never transfer previously submitted contact details.
    #[Scope]
    protected function receivedBy(Builder $query, User $owner): void
    {
        $query->where('owner_id', $owner->id)->whereNull('withdrawn_at')
            ->whereHas('listing.employer', fn ($company) => $company
                ->where('user_id', $owner->id)->where('status', EmployerStatus::Active));
    }
}
