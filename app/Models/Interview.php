<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class Interview extends Model
{
    public const FORMATS = ['video' => 'Video call', 'phone' => 'Phone call', 'onsite' => 'In person'];

    public const DURATIONS = [15, 30, 45, 60, 90, 120];

    protected $attributes = ['status' => 'proposed', 'revision' => 1];

    protected $hidden = ['location'];

    protected function casts(): array
    {
        return [
            'location' => 'encrypted', 'slots' => 'array', 'starts_at' => 'immutable_datetime',
            'active_until' => 'immutable_datetime', 'duration' => 'integer', 'revision' => 'integer',
        ];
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
    protected function forCandidate(Builder $query, int $candidateId): void
    {
        $query->where(fn ($q) => $q->whereHas('submission', fn ($entry) => $entry->where('user_id', $candidateId))
            ->orWhereHas('contact.profile', fn ($profile) => $profile->where('user_id', $candidateId)));
    }

    // Only expired, unanswered offers may be reissued. Respect an explicit decline or cancellation.
    public function canRetry(): bool
    {
        return ! $this->starts_at && ! $this->active_until->isFuture() && in_array($this->status, ['proposed', 'requested'], true);
    }

    public function canChange(): bool
    {
        return ($this->starts_at ?? $this->active_until)->isFuture() && $this->active_until->isFuture();
    }

    public function availableSlots(): array
    {
        if ($this->status !== 'proposed' || ! $this->canChange()) {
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

        return $this->availableSlots() ? ($this->starts_at ? 'New times offered' : 'Awaiting confirmation') : 'Confirmed';
    }
}
