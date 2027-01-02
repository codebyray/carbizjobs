<?php

namespace App\Services;

use App\Enums\ApplicationTemplate;
use App\Models\Interview;
use App\Models\InterviewPreparation;
use App\Models\JobApplication;
use App\Models\JobListing;
use App\Models\JobOffer;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

final class CandidateActions
{
    public const FILTERS = [
        'question' => 'Questions', 'invitation' => 'Invitations', 'schedule' => 'Scheduling',
        'offer' => 'Job offers', 'follow' => 'Follow-ups',
    ];

    public function queue(User $viewer, ?string $kind = null, int $page = 1, bool $preview = false): array
    {
        abort_unless($viewer->can(['candidate-portal', 'applications.own.view']), 403);

        $now = CarbonImmutable::now(JobApplication::TIMEZONE);
        $tasks = collect();
        if ($viewer->can('applications.own.update')) {
            $this->replies($viewer, $tasks);
            $this->appointments($viewer, $tasks);
            $this->offers($viewer, $tasks);
        }

        foreach ($viewer->applications()->active()->whereNotNull('follow_up_on')->get(['id', 'follow_up_on']) as $entry) {
            $tasks->push([
                'kind' => 'follow', 'id' => $entry->id, 'route' => 'candidate.applications.edit',
                'label' => 'Review follow-up', 'at' => $entry->follow_up_on->toImmutable()->shiftTimezone(JobApplication::TIMEZONE)->endOfDay(),
            ]);
        }

        $reminders = InterviewPreparation::pendingFor($viewer)
            ->with(['interview:id,application_submission_id,contact_request_id,job_listing_id',
                'interview.submission:id,job_title,company_name', 'interview.listing:id,title',
                'interview.contact:id,employer_id', 'interview.contact.company:id,name'])
            ->get(['interview_id', 'follow_up_at']);
        foreach ($reminders as $reminder) {
            $meeting = $reminder->interview;
            $tasks->push([
                'kind' => 'follow', 'id' => $meeting->id, 'route' => 'interviews.follow-up',
                'label' => 'Interview follow-up', 'job' => $meeting->position(), 'company' => $meeting->companyName(),
                'at' => $reminder->follow_up_at->setTimezone(JobApplication::TIMEZONE)->endOfDay(),
            ]);
        }

        // A request's arrival time orders replies. It is never a deadline.
        $counts = $tasks->countBy('kind');
        $total = $tasks->count();
        $filtered = $kind ? $tasks->where('kind', $kind) : $tasks;
        $size = $preview ? 3 : 12;
        $page = min($page, max(1, (int) ceil($filtered->count() / $size)));
        $soon = $now->addHours(48);
        $today = $now->endOfDay();
        $items = $filtered->sortBy(fn ($task) => [
            match ($task['kind']) {
                'offer', 'schedule' => $task['at']->lte($soon) ? 0 : 3,
                'follow' => $task['at']->lte($today) ? 1 : 4,
                default => 2,
            },
            $task['at']->timestamp, $task['kind'], $task['id'],
        ])->forPage($page, $size);
        $actions = new LengthAwarePaginator($this->withFollowUps($viewer, $items), $filtered->count(), $size, $page, [
            'path' => route('candidate.actions.index'), 'query' => ['kind' => $kind],
        ]);

        $hasInterviewFollowUps = $reminders->isNotEmpty();

        return compact('hasInterviewFollowUps', 'actions', 'counts', 'total', 'kind', 'preview', 'now', 'soon');
    }

    private function replies(User $viewer, Collection $tasks): void
    {
        $entries = $viewer->submissions()->contactable()->whereNull('rejected_at')->whereNull('hired_at')
            ->whereNull('replied_at')
            ->where(fn ($q) => $q->whereNotNull('invited_at')->orWhereHas('latestCommunication',
                fn ($message) => $message->where('kind', ApplicationTemplate::Question)->whereNull('answered_at')))
            ->whereNotExists(JobOffer::whereColumn('job_offers.owner_id', 'application_submissions.owner_id')
                ->whereColumn('job_offers.candidate_id', 'application_submissions.user_id')
                ->whereColumn('job_offers.job_listing_id', 'application_submissions.job_listing_id')
                ->whereNull('superseded_at')->undecidedOrAccepted())
            ->with(['latestCommunication' => fn ($q) => $q->select(['application_communications.id', 'application_communications.application_submission_id', 'created_at'])])
            ->get(['id', 'job_title', 'company_name', 'invited_at']);

        foreach ($entries as $entry) {
            $at = $entry->invited_at ?? $entry->latestCommunication?->created_at;
            if ($at) {
                $tasks->push([
                    'kind' => $entry->invited_at ? 'invitation' : 'question', 'id' => $entry->id,
                    'label' => $entry->invited_at ? 'Reply to invitation' : 'Answer question',
                    'job' => $entry->job_title, 'company' => $entry->company_name,
                    'route' => 'candidate.submissions.show', 'at' => $at->setTimezone(JobApplication::TIMEZONE),
                ]);
            }
        }
    }

    private function appointments(User $viewer, Collection $tasks): void
    {
        $meetings = Interview::visibleTo($viewer)->forCandidate($viewer->id)
            ->where('status', 'proposed')->where('active_until', '>', now())
            ->with(['submission:id,job_title,company_name', 'listing:id,title', 'contact:id,employer_id', 'contact.company:id,name'])
            ->get(['id', 'application_submission_id', 'contact_request_id', 'job_listing_id', 'status', 'slots', 'starts_at', 'active_until', 'booking_until']);

        foreach ($meetings as $meeting) {
            $slots = $meeting->booking_until ? [] : $meeting->availableSlots();
            if (! $meeting->openForBooking() && ! $slots) {
                continue;
            }
            // A replacement must be chosen before the original appointment starts.
            $until = min($meeting->booking_until ?? max($slots), $meeting->starts_at ?? $meeting->active_until);
            $tasks->push([
                'kind' => 'schedule', 'id' => $meeting->id, 'route' => 'interviews.show',
                'label' => $meeting->starts_at ? 'Review new times' : 'Choose interview time',
                'job' => $meeting->position(), 'company' => $meeting->companyName(),
                'at' => $until->setTimezone(JobApplication::TIMEZONE),
            ]);
        }
    }

    private function offers(User $viewer, Collection $tasks): void
    {
        $offers = JobOffer::visibleTo($viewer)->where('candidate_id', $viewer->id)->pending()->whereNull('hired_at')
            ->with(['submission:id,job_title,company_name', 'listing:id,title,is_confidential,employer_id', 'listing.employer:id,name'])
            ->get(['id', 'application_submission_id', 'job_listing_id', 'expires_at']);

        foreach ($offers as $offer) {
            $tasks->push([
                'kind' => 'offer', 'id' => $offer->id, 'route' => 'offers.show', 'label' => 'Review offer',
                'job' => $offer->submission?->job_title ?? $offer->listing->title,
                'company' => $offer->submission?->company_name ?? $offer->listing->publicCompanyName(),
                'at' => $offer->expires_at->setTimezone(JobApplication::TIMEZONE),
            ]);
        }
    }

    private function withFollowUps(User $viewer, Collection $items): Collection
    {
        $ids = $items->where('route', 'candidate.applications.edit')->pluck('id');
        if ($ids->isEmpty()) {
            return $items;
        }
        $entries = $viewer->applications()->active()->whereKey($ids)->whereNotNull('follow_up_on')->withListing()
            ->get(['id', 'label', 'private_company', 'job_listing_id', 'external_job_id'])->keyBy('id');

        return $items->map(function ($task) use ($entries) {
            if ($task['route'] !== 'candidate.applications.edit') {
                return $task;
            }
            $entry = $entries->get($task['id']);
            if (! $entry) {
                return null;
            }
            $listing = $entry->listing();

            return $task + [
                'job' => $entry->label ?: ($listing?->title ?? 'Listing unavailable'),
                'company' => $listing instanceof JobListing ? $listing->publicCompanyName() : ($listing?->company_name ?? $entry->private_company ?? 'Private tracker'),
            ];
        })->filter();
    }
}
