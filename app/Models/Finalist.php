<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class Finalist extends Model
{
    public const STATUSES = ['review' => 'In review', 'hold' => 'On hold', 'offer' => 'Selected for offer',
        'pass' => 'Not advancing', 'removed' => 'Removed'];

    public const OPEN = ['review', 'hold'];

    protected $attributes = ['status' => 'review', 'round' => 1, 'revision' => 1];

    public function listing(): BelongsTo
    {
        return $this->belongsTo(JobListing::class, 'job_listing_id');
    }

    public function submission(): BelongsTo
    {
        return $this->belongsTo(ApplicationSubmission::class, 'application_submission_id');
    }

    public function card(): BelongsTo
    {
        return $this->belongsTo(PipelineEntry::class, 'pipeline_entry_id');
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(FinalistReview::class);
    }

    public function decisions(): HasMany
    {
        return $this->hasMany(FinalistDecision::class);
    }

    // A review assignment never grants access to either source. Recheck the exact
    // person, position, team and any later Quick Apply link on every request.
    #[Scope]
    protected function sourceFor(Builder $query, User $viewer): void
    {
        if (! $viewer->hasVerifiedEmail() || ! $viewer->can(['employer-portal', 'jobs.own.view', 'applications.own.view', 'applications.own.update'])) {
            $query->whereRaw('1 = 0');

            return;
        }
        $application = fn ($q) => $q->readableByEmployer($viewer)
            ->whereColumn('application_submissions.owner_id', 'finalists.owner_id')
            ->whereColumn('application_submissions.job_listing_id', 'finalists.job_listing_id')
            ->whereColumn('application_submissions.user_id', 'finalists.candidate_id');
        $query->where('candidate_id', '!=', $viewer->id)->where(fn ($q) => $q->whereHas('submission', $application)
            ->orWhereHas('card', fn ($card) => $card->forTeam($viewer, true)
                ->whereColumn('pipeline_entries.user_id', 'finalists.owner_id')
                ->whereColumn('pipeline_entries.job_listing_id', 'finalists.job_listing_id')
                ->where(fn ($link) => $link->whereHas('submission', $application)
                    ->orWhere(fn ($sourced) => $sourced->whereNull('application_submission_id')
                        ->whereHas('profile', fn ($profile) => $profile->whereColumn('candidate_profiles.user_id', 'finalists.candidate_id'))))));
    }

    #[Scope]
    protected function visibleTo(Builder $query, User $viewer): void
    {
        $query->sourceFor($viewer)->where(fn ($q) => $q->where('owner_id', $viewer->id)
            ->orWhere(fn ($assigned) => $assigned->whereIn('status', self::OPEN)
                ->whereHas('reviews', fn ($reviews) => $reviews->where('reviewer_id', $viewer->id)
                    ->whereColumn('finalist_reviews.round', 'finalists.round')->whereNull('cancelled_at'))));
    }

    public static function links(User $viewer, iterable $candidates): array
    {
        $pairs = collect($candidates);
        if ($pairs->isEmpty() || ! $viewer->can('applications.own.update')) {
            return [];
        }

        return self::query()->visibleTo($viewer)->whereIn('job_listing_id', $pairs->pluck(0))
            ->whereIn('candidate_id', $pairs->pluck(1))->get(['id', 'candidate_id', 'job_listing_id'])
            ->mapWithKeys(fn ($item) => [$item->job_listing_id.'-'.$item->candidate_id => $item->id])->all();
    }

    public function application(): ?ApplicationSubmission
    {
        return $this->submission ?? $this->card?->submission;
    }

    public function person(): string
    {
        return $this->application()?->applicant['name'] ?? $this->card?->profile?->display_name ?? 'Candidate';
    }

    public function source(): array
    {
        return ($entry = $this->application()) ? ['application', $entry->id] : ['pipeline', $this->pipeline_entry_id];
    }

    public function canReview(): bool
    {
        $entry = $this->application();
        $card = $this->card ?? $entry?->pipelineEntry;

        return ! $entry?->withdrawn_at && ! $entry?->rejected_at && ! $entry?->hired_at
            && (! $card || (! in_array($card->stage, PipelineEntry::CLOSED, true) && ! $card->confirmedHire()->exists()));
    }
}
