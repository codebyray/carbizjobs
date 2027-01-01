<?php

namespace App\Models;

use App\Enums\EmployerStatus;
use App\Enums\NoticeTopic;
use App\Services\NoticeCenter;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

final class JobOffer extends Model
{
    protected $attributes = ['status' => 'pending', 'revision' => 1];

    protected $hidden = ['terms'];

    protected function casts(): array
    {
        return [
            'terms' => 'encrypted:array', 'revision' => 'integer', 'expires_at' => 'immutable_datetime',
            'hired_at' => 'immutable_datetime', 'hiring_started_at' => 'immutable_datetime', 'closed_listing' => 'boolean',
            'resolved_at' => 'immutable_datetime', 'superseded_at' => 'immutable_datetime',
        ];
    }

    public function newHire(): HasOne
    {
        return $this->hasOne(NewHire::class);
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(JobListing::class, 'job_listing_id');
    }

    public function submission(): BelongsTo
    {
        return $this->belongsTo(ApplicationSubmission::class, 'application_submission_id');
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(ContactRequest::class, 'contact_request_id');
    }

    #[Scope]
    protected function visibleTo(Builder $query, User $viewer): void
    {
        $query->where(function ($people) use ($viewer) {
            $owner = $viewer->can(['employer-portal', 'jobs.own.view', 'applications.own.view']);
            $candidate = $viewer->can(['candidate-portal', 'applications.own.view']);
            $people->whereIn('owner_id', $owner ? [$viewer->id] : [])
                ->orWhereIn('candidate_id', $candidate ? [$viewer->id] : []);
        })->eligibleForHiring();
    }

    #[Scope]
    protected function eligibleForHiring(Builder $query): void
    {
        $query->whereHas('listing', fn ($job) => $job->whereColumn('job_listings.employer_id', 'job_offers.employer_id')
            ->whereHas('employer', fn ($company) => $company->whereColumn('employers.user_id', 'job_offers.owner_id')
                ->where('status', EmployerStatus::Active)))
            ->where(fn ($source) => $source
                ->whereHas('submission', fn ($entry) => $entry->contactable()
                    ->whereColumn('application_submissions.user_id', 'job_offers.candidate_id')
                    ->whereColumn('application_submissions.owner_id', 'job_offers.owner_id')
                    ->whereColumn('application_submissions.job_listing_id', 'job_offers.job_listing_id'))
                ->orWhereHas('contact', fn ($contact) => $contact->activeConversation()
                    ->whereColumn('contact_requests.sender_id', 'job_offers.owner_id')
                    ->whereColumn('contact_requests.employer_id', 'job_offers.employer_id')
                    ->whereHas('profile', fn ($p) => $p->whereColumn('candidate_profiles.user_id', 'job_offers.candidate_id')
                        ->whereHas('user', fn ($user) => $user->activePortalMember('candidate', 'candidate.dashboard.view', 'applications.own.view')))
                    ->whereNotExists(MessageReport::paused()->where(fn ($paused) => $paused
                        ->whereColumn('sender_id', 'job_offers.candidate_id')->orWhereColumn('sender_id', 'job_offers.owner_id')))));
    }

    #[Scope]
    protected function pending(Builder $query): void
    {
        $query->whereNull('superseded_at')->where('status', 'pending')->where('expires_at', '>', now());
    }

    #[Scope]
    protected function forApplication(Builder $query, ApplicationSubmission $application): void
    {
        $query->where('job_listing_id', $application->job_listing_id)->where('owner_id', $application->owner_id)
            ->where('candidate_id', $application->user_id)->whereNull('superseded_at');
    }

    #[Scope]
    protected function undecidedOrAccepted(Builder $query): void
    {
        $query->where(fn ($offers) => $offers->where('status', 'accepted')->orWhere(fn ($open) => $open->pending()));
    }

    public function versions(): Builder
    {
        return self::where('owner_id', $this->owner_id)->where('candidate_id', $this->candidate_id)
            ->where('job_listing_id', $this->job_listing_id);
    }

    public function state(): string
    {
        if ($this->hired_at) {
            return 'hired';
        }

        if ($this->status !== 'pending') {
            return $this->status;
        }

        if ($this->expires_at->lte($this->superseded_at ?? now())) {
            return 'expired';
        }

        return $this->superseded_at ? 'revised' : 'pending';
    }

    public function hasClosedApplication(): bool
    {
        // A separate profile connection cannot bypass a withdrawal or rejection for the same position.
        $entry = ApplicationSubmission::where('job_listing_id', $this->job_listing_id)->where('user_id', $this->candidate_id)
            ->lockForUpdate()->first(['withdrawn_at', 'rejected_at']);

        return $entry && ($entry->withdrawn_at || $entry->rejected_at);
    }

    public function canRevise(): bool
    {
        return ! $this->superseded_at && ! in_array($this->status, ['accepted', 'declined'], true) && ! $this->hasClosedApplication();
    }

    public function sendNotice(): void
    {
        $state = $this->hired_at ? 'hired' : $this->status;
        $reply = in_array($state, ['accepted', 'declined'], true);
        $title = match ($state) {
            'pending' => $this->revision === 1 ? 'New job offer' : 'Revised job offer',
            'hired' => 'Hire confirmed',
            'withdrawn' => 'Job offer withdrawn',
            'accepted' => 'Job offer accepted',
            'declined' => 'Job offer declined',
        };

        NoticeCenter::send(User::findOrFail($reply ? $this->owner_id : $this->candidate_id), NoticeTopic::Offers,
            $title, 'Sign in to review the private offer and its current status.', 'offers.show', ['offer' => $this->id],
            "offer-{$this->id}-$state", compact('state'));
    }
}
