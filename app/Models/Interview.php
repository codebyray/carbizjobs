<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class Interview extends Model
{
    public const FORMATS = ['video' => 'Video call', 'phone' => 'Phone call', 'onsite' => 'In person'];

    public const DURATIONS = [15, 30, 45, 60, 90, 120];

    public const TYPES = [
        'general' => 'Interview', 'screen' => 'Initial screening', 'skills' => 'Skills assessment',
        'team' => 'Team interview', 'final' => 'Final interview',
    ];

    public const OUTCOMES = ['completed' => 'Completed', 'no_show' => 'No-show', 'cancelled' => 'Cancelled'];

    protected $attributes = ['status' => 'proposed', 'revision' => 1, 'round_number' => 1, 'round_type' => 'general', 'management_revision' => 1];

    protected $hidden = ['location', 'scorecards', 'preparation', 'attendance', 'recorded_at', 'management_revision'];

    protected function casts(): array
    {
        return [
            'reschedule_requested_at' => 'immutable_datetime',
            'preparation' => 'encrypted', 'recorded_at' => 'immutable_datetime',
            'interviewer_approved_at' => 'immutable_datetime', 'management_revision' => 'integer', 'round_number' => 'integer',
            'location' => 'encrypted', 'slots' => 'array', 'booking_until' => 'immutable_datetime', 'starts_at' => 'immutable_datetime',
            'active_until' => 'immutable_datetime', 'duration' => 'integer', 'revision' => 'integer',
        ];
    }

    public function interviewer(): BelongsTo
    {
        return $this->belongsTo(HiringMember::class, 'interviewer_id');
    }

    public function scorecards(): HasMany
    {
        return $this->hasMany(InterviewScorecard::class);
    }

    public function rounds(): Builder
    {
        return self::where('job_listing_id', $this->job_listing_id)
            ->where('application_submission_id', $this->application_submission_id)
            ->where('contact_request_id', $this->contact_request_id);
    }

    public static function nextRound(?self $last): int
    {
        return ($last?->round_number ?? 1) + (int) ($last?->attendance === 'completed');
    }

    public function roundLabel(): string
    {
        return 'Round '.$this->round_number.' · '.self::TYPES[$this->round_type];
    }

    #[Scope]
    protected function needsAttendance(Builder $query): void
    {
        $query->whereNotNull('starts_at')->where('active_until', '<=', now())->whereNull('attendance')
            ->whereNotIn('status', ['cancelled', 'declined']);
    }

    public function isScheduled(): bool
    {
        return $this->starts_at && $this->active_until->isFuture()
            && ! in_array($this->status, ['cancelled', 'declined'], true);
    }

    public function canRecord(): bool
    {
        return $this->starts_at && ! $this->active_until->isFuture()
            && ! in_array($this->status, ['cancelled', 'declined'], true);
    }

    public function outcome(): string
    {
        return $this->attendance ? self::OUTCOMES[$this->attendance] : ($this->canRecord() ? 'Needs attendance' : $this->label());
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(ContactRequest::class, 'contact_request_id');
    }

    public function submission(): BelongsTo
    {
        return $this->belongsTo(ApplicationSubmission::class, 'application_submission_id');
    }

    public function ownerId(): int
    {
        return $this->application_submission_id ? $this->submission->owner_id : $this->contact->sender_id;
    }

    public function candidateId(): int
    {
        return $this->application_submission_id ? $this->submission->user_id : $this->contact->profile->user_id;
    }

    public function candidateName(): string
    {
        return $this->application_submission_id ? $this->submission->applicant['name'] : $this->contact->profile->display_name;
    }

    public function companyName(): string
    {
        return $this->application_submission_id ? $this->submission->company_name : $this->contact->company->name;
    }

    public function position(): string
    {
        return $this->application_submission_id ? $this->submission->job_title : $this->listing->title;
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(JobListing::class, 'job_listing_id');
    }

    #[Scope]
    protected function visibleTo(Builder $query, User $viewer): void
    {
        $contacts = ContactRequest::conversationsFor($viewer)
            ->whereExists(fn ($jobs) => $jobs->selectRaw('1')->from('job_listings')->whereNull('job_listings.deleted_at')
                ->whereColumn('job_listings.id', 'interviews.job_listing_id')
                ->whereColumn('job_listings.employer_id', 'contact_requests.employer_id'));
        if (! $viewer->can(['employer-portal', 'jobs.own.view', 'applications.own.view'])) {
            $contacts->where('sender_id', '!=', $viewer->id);
        }
        if (! $viewer->can(['candidate-portal', 'profile.own.view', 'applications.own.view'])) {
            $contacts->where('sender_id', $viewer->id);
        }
        // A Quick Apply invitation authorizes only the original two participants.
        // Reading a shared application as a recruiter grants no calendar access.
        $query->where(function ($access) use ($contacts, $viewer) {
            $access->where(fn ($thread) => $thread->whereNull('interviews.application_submission_id')
                ->whereIn('contact_request_id', $contacts->select('id')))
                ->orWhere(fn ($direct) => $direct->whereNull('contact_request_id')
                    ->whereHas('submission', fn ($entry) => $entry->interviewEligible()
                        ->whereColumn('application_submissions.job_listing_id', 'interviews.job_listing_id')
                        ->where(fn ($people) => $people->where('owner_id', $viewer->id)->orWhere('user_id', $viewer->id))));
        });
    }

    #[Scope]
    protected function endedFor(Builder $query, User $candidate): void
    {
        // A candidate can reflect when the appointment ends, independently of private staff attendance records.
        $query->visibleTo($candidate)->forCandidate($candidate->id)->whereNotNull('starts_at')
            ->where('active_until', '<=', now())->whereNotIn('status', ['cancelled', 'declined']);
    }

    #[Scope]
    protected function scheduled(Builder $query): void
    {
        $query->whereNotNull('starts_at')->where('active_until', '>', now())
            ->whereNotIn('status', ['cancelled', 'declined']);
    }

    #[Scope]
    protected function forCandidate(Builder $query, int $candidateId): void
    {
        $query->where(fn ($q) => $q->whereHas('submission', fn ($entry) => $entry->where('user_id', $candidateId))
            ->orWhereHas('contact.profile', fn ($profile) => $profile->where('user_id', $candidateId)));
    }

    #[Scope]
    protected function ownedBy(Builder $query, User $owner): void
    {
        $query->visibleTo($owner)->whereHas('listing.employer', fn ($company) => $company->where('user_id', $owner->id));
    }

    #[Scope]
    protected function assignedTo(Builder $query, User $viewer): void
    {
        $query->approvedInterviewer($viewer)->where('active_until', '>', now());
    }

    #[Scope]
    protected function completed(Builder $query): void
    {
        $query->where('attendance', 'completed')->whereNotNull('starts_at')
            ->where('active_until', '<=', now())->whereNotIn('interviews.status', ['cancelled', 'declined']);
    }

    #[Scope]
    protected function reviewableBy(Builder $query, User $viewer): void
    {
        $query->completed()->where(fn ($access) => $access
            ->where(fn ($owner) => $owner->ownedBy($viewer))
            ->orWhere(fn ($assigned) => $assigned->approvedInterviewer($viewer)));
    }

    // The meeting brief expires at the end. Scoring still requires the original active assignment.
    #[Scope]
    protected function approvedInterviewer(Builder $query, User $viewer): void
    {
        $blocked = ContactRequest::where('sender_id', $viewer->id)->where('status', 'blocked');
        $query->whereNotNull('interviewer_approved_at')->whereNotNull('starts_at')
            ->whereNotIn('status', ['cancelled', 'declined'])
            ->whereHas('interviewer', fn ($seat) => $seat->availableTo($viewer)->recruiters()
                ->whereNotIn('user_id', MessageReport::paused()->select('sender_id'))
                ->whereExists(fn ($jobs) => $jobs->selectRaw('1')->from('job_listings')
                    ->whereColumn('job_listings.id', 'interviews.job_listing_id')
                    ->whereColumn('job_listings.employer_id', 'hiring_members.employer_id')->whereNull('job_listings.deleted_at')))
            ->where(fn ($source) => $source
                ->whereHas('submission', fn ($entry) => $entry->interviewEligible()
                    ->whereColumn('application_submissions.job_listing_id', 'interviews.job_listing_id')
                    ->where('user_id', '!=', $viewer->id)
                    ->whereNotExists((clone $blocked)->whereHas('profile', fn ($p) => $p
                        ->whereColumn('candidate_profiles.user_id', 'application_submissions.user_id'))))
                ->orWhereHas('contact', fn ($contact) => $contact->activeConversation()
                    ->whereHas('profile', fn ($profile) => $profile->where('user_id', '!=', $viewer->id))
                    ->whereNotIn('candidate_profile_id', $blocked->select('candidate_profile_id'))
                    ->whereExists(fn ($jobs) => $jobs->selectRaw('1')->from('job_listings')
                        ->whereColumn('job_listings.id', 'interviews.job_listing_id')
                        ->whereColumn('job_listings.employer_id', 'contact_requests.employer_id'))));
    }

    // A replacement uses a new record. A declined invitation stays closed.
    public function canRetry(): bool
    {
        return ! $this->active_until->isFuture() && ($this->status === 'cancelled'
            || (! $this->starts_at && in_array($this->status, ['proposed', 'requested'], true)));
    }

    public function canRescheduleCancellation(): bool
    {
        if ($this->status !== 'cancelled' || ! $this->canRetry()
            || $this->rounds()->where('id', '>', $this->id)->exists()) {
            return false;
        }

        if ($this->application_submission_id) {
            if ($this->submission->hired_at || $this->submission->rejected_at || $this->submission->withdrawn_at) {
                return false;
            }
        } elseif (! PipelineEntry::whereKey($this->pipeline_entry_id)->where('user_id', $this->ownerId())
            ->where('job_listing_id', $this->job_listing_id)->whereNotIn('stage', PipelineEntry::CLOSED)->exists()) {
            return false;
        }

        return ! JobOffer::where('owner_id', $this->ownerId())->where('candidate_id', $this->candidateId())
            ->where('job_listing_id', $this->job_listing_id)->whereNull('superseded_at')->undecidedOrAccepted()->exists()
            && ! self::query()->forCandidate($this->candidateId())->where('job_listing_id', $this->job_listing_id)
                ->where('active_until', '>', now())->exists();
    }

    public function canChange(): bool
    {
        return ($this->starts_at ?? $this->active_until)->isFuture() && $this->active_until->isFuture();
    }

    public function openForBooking(): bool
    {
        return $this->status === 'proposed' && $this->booking_until?->isFuture() && $this->canChange();
    }

    public function availableSlots(): array
    {
        if ($this->status !== 'proposed' || ! $this->canChange() || ($this->booking_until && ! $this->openForBooking())) {
            return [];
        }

        return array_filter(array_map(fn ($slot) => CarbonImmutable::parse($slot, 'UTC'), $this->slots),
            fn ($time) => $time->isFuture());
    }

    public function label(): string
    {
        if (in_array($this->status, ['cancelled', 'declined'], true)) {
            return ucfirst($this->status);
        }
        if (! $this->active_until->isFuture()) {
            return $this->starts_at ? 'Past interview' : 'Expired';
        }
        if ($this->starts_at && ! $this->canChange()) {
            return 'In progress';
        }
        if ($this->status === 'requested') {
            return 'New times requested';
        }

        if ($this->openForBooking()) {
            return $this->starts_at ? 'Choose a replacement' : 'Self-scheduling open';
        }

        return $this->availableSlots() ? ($this->starts_at ? 'New times offered' : 'Awaiting confirmation') : 'Confirmed';
    }
}
