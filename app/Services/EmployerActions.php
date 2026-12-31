<?php

namespace App\Services;

use App\Models\ApplicationSubmission;
use App\Models\JobOffer;
use App\Models\PipelineEntry;
use App\Models\RecruitingTask;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

final class EmployerActions
{
    public const DEFAULTS = ['review' => 2, 'response' => 5, 'schedule' => 2, 'decision' => 3];

    public const FILTERS = [
        'review' => 'Review', 'response' => 'Respond', 'follow' => 'Follow-ups',
        'schedule' => 'Scheduling', 'decision' => 'Decisions', 'task' => 'Team tasks',
    ];

    public static function allowed(User $user): bool
    {
        return $user->can(['employer-portal', 'jobs.own.view', 'applications.own.view', 'applications.own.update']);
    }

    public function applicationTasks(User $viewer, ?int $application = null, bool $unansweredOnly = false): Collection
    {
        abort_unless(self::allowed($viewer), 403);
        $deadlines = ($viewer->recruiting_deadlines ?? []) + self::DEFAULTS;
        $tasks = collect();

        // Only project workflow metadata. Load names for the visible page after prioritizing.
        ApplicationSubmission::readableByEmployer($viewer)->contactable()
            ->when($unansweredOnly, fn ($q) => $q->whereNull('invited_at'))
            ->when($application !== null, fn ($q) => $q->whereKey($application))
            ->whereNull('rejected_at')->whereNull('hired_at')
            ->where(fn ($q) => $q->where('owner_id', $viewer->id)->orWhere(fn ($shared) => $shared
                ->whereNull('reviewed_at')->whereNull('invited_at')
                ->whereNotExists(JobOffer::whereColumn('job_offers.owner_id', 'application_submissions.owner_id')
                    ->whereColumn('job_offers.job_listing_id', 'application_submissions.job_listing_id')
                    ->whereColumn('job_offers.candidate_id', 'application_submissions.user_id'))))
            ->select(['id', 'user_id', 'owner_id', 'job_listing_id', 'created_at', 'share_with_recruiter', 'reviewed_at', 'invited_at', 'replied_at', 'interview_reply'])
            ->chunkById(300, function ($entries) use ($tasks, $viewer, $deadlines) {
                $owned = $entries->where('owner_id', $viewer->id);
                $owned->whereNull('invited_at')->whereNotNull('reviewed_at')->load(['latestCommunication' => fn ($q) => $q
                    ->select(['application_communications.id', 'application_communications.application_submission_id', 'kind', 'answered_at'])]);
                $owned->where('interview_reply', 'interested')->load(['latestInterview' => fn ($q) => $q->visibleTo($viewer)
                    ->select(['interviews.id', 'interviews.application_submission_id', 'status', 'starts_at', 'active_until', 'attendance', 'updated_at', 'reschedule_requested_at'])]);
                $offers = $owned->isEmpty() ? collect() : JobOffer::visibleTo($viewer)
                    ->where('owner_id', $viewer->id)->whereNull('superseded_at')
                    ->whereIn('job_listing_id', $owned->pluck('job_listing_id'))
                    ->whereIn('candidate_id', $owned->pluck('user_id'))
                    ->get(['id', 'job_listing_id', 'candidate_id', 'status', 'hired_at', 'expires_at', 'resolved_at'])
                    ->keyBy(fn ($offer) => $offer->job_listing_id.'-'.$offer->candidate_id);

                foreach ($entries as $entry) {
                    $offer = $offers->get($entry->job_listing_id.'-'.$entry->user_id);
                    $next = $this->next($entry, $offer);
                    if ($next) {
                        [$kind, $label, $since, $target] = $next;
                        $due = $since->toImmutable()->addDays($deadlines[$kind])->setTimezone(PipelineEntry::TIMEZONE);
                        $tasks->push(compact('kind', 'label', 'due', 'target') + [
                            'id' => $entry->id, 'owned' => $viewer->id === $entry->owner_id,
                            'shared' => $entry->share_with_recruiter, 'since' => $since->toImmutable(),
                            'reply' => $kind === 'response' ? $entry->latestCommunication?->id : null,
                        ]);
                    }
                }
            });

        return $tasks;
    }

    public function queue(User $viewer, ?string $kind = null, int $page = 1, bool $preview = false): array
    {
        $deadlines = ($viewer->recruiting_deadlines ?? []) + self::DEFAULTS;
        $now = CarbonImmutable::now(PipelineEntry::TIMEZONE);
        $tasks = $this->applicationTasks($viewer);

        PipelineEntry::forTeam($viewer, true)->whereNotIn('stage', PipelineEntry::CLOSED)
            ->where(fn ($q) => $q->where('user_id', $viewer->id)->orWhere('assigned_to', $viewer->id))
            ->where(fn ($q) => $q->whereNull('application_submission_id')->orWhereHas('submission',
                fn ($entry) => $entry->contactable()->whereNull('hired_at')->whereNull('rejected_at')))
            ->where('follow_up_on', '<=', $now->toDateString())
            ->get(['id', 'follow_up_on'])->each(function ($card) use ($tasks) {
                $tasks->push([
                    'id' => $card->id, 'kind' => 'follow', 'label' => 'Follow up with candidate',
                    'due' => $card->follow_up_on->shiftTimezone(PipelineEntry::TIMEZONE)->endOfDay(),
                    'target' => ['employer.pipeline.index', ['entry' => $card->id]],
                ]);
            });

        RecruitingTask::where('assignee_id', $viewer->id)->where('status', 'open')
            ->whereHas('card', fn ($q) => $q->forTeam($viewer, true))
            ->orderBy('id')->get(['id', 'pipeline_entry_id', 'due_on'])->each(function ($task) use ($tasks) {
                $tasks->push([
                    'id' => $task->pipeline_entry_id, 'task_id' => $task->id, 'kind' => 'task', 'label' => 'View task',
                    'due' => $task->due_on->shiftTimezone(PipelineEntry::TIMEZONE)->endOfDay(),
                    'target' => ['employer.pipeline.record', ['id' => $task->pipeline_entry_id, 'tab' => 'team']],
                ]);
            });

        $counts = $tasks->countBy('kind');
        $total = $tasks->count();
        $filtered = $kind ? $tasks->where('kind', $kind) : $tasks;
        $overdue = $filtered->where('due', '<=', $now)->count();
        $size = $preview ? 3 : 12;
        $items = $filtered->sortBy([['due', 'asc'], ['id', 'asc'], ['kind', 'asc']])->forPage($page, $size);
        $actions = new LengthAwarePaginator($this->details($viewer, $items), $filtered->count(), $size, $page, [
            'path' => route('employer.actions.index'), 'query' => ['kind' => $kind],
        ]);

        return compact('actions', 'counts', 'overdue', 'total', 'deadlines', 'kind', 'preview', 'now');
    }

    /** @return array{string, string, CarbonInterface, array}|null */
    private function next(ApplicationSubmission $entry, ?JobOffer $offer): ?array
    {
        $inbox = ['employer.applicants.index', ['application' => $entry->id]];
        if ($offer) {
            return match ($offer->state()) {
                'accepted' => ['decision', 'Complete hiring', $offer->resolved_at, ['offers.show', $offer->id]],
                'expired', 'withdrawn' => ['decision', 'Review offer outcome', $offer->resolved_at ?? $offer->expires_at, $inbox],
                default => null,
            };
        }

        // A review or private stage change does not reset the original response deadline.
        if (! $entry->invited_at) {
            if (! $entry->reviewed_at) {
                return ['review', 'Review application', $entry->created_at, $inbox];
            }
            $last = $entry->latestCommunication;
            if ($last) {
                return $last->answered_at ? ['response', 'Review candidate reply', $last->answered_at, $inbox] : null;
            }

            return ['response', 'Respond to applicant', $entry->created_at, $inbox];
        }

        if (! $entry->replied_at || $entry->interview_reply !== 'interested') {
            return null;
        }

        $meeting = $entry->latestInterview;
        if ($meeting?->status === 'cancelled') {
            return $meeting->reschedule_requested_at
                ? ['schedule', 'Reschedule interview', $meeting->reschedule_requested_at, ['interviews.application.create', $entry->id]]
                : null;
        }
        if (! $meeting || $meeting->canRetry()) {
            return ['schedule', $meeting ? 'Offer new times' : 'Schedule interview',
                $meeting?->active_until ?? $entry->replied_at, ['interviews.application.create', $entry->id]];
        }
        if ($meeting->status === 'requested' && $meeting->canChange()) {
            return ['schedule', 'Respond to time request', $meeting->updated_at, ['interviews.show', $meeting->id]];
        }
        if ($meeting->canRecord()) {
            return $meeting->attendance
                ? ['decision', 'Decide next steps', $meeting->active_until, $inbox]
                : ['decision', 'Record attendance', $meeting->active_until, ['interviews.show', $meeting->id]];
        }

        return null;
    }

    private function details(User $viewer, Collection $items): Collection
    {
        if ($items->isEmpty()) {
            return collect();
        }

        $follow = $items->whereIn('kind', ['follow', 'task']);
        $titles = RecruitingTask::whereKey($items->pluck('task_id')->filter()->all())
            ->where('assignee_id', $viewer->id)->where('status', 'open')->get(['id', 'title'])->keyBy('id');
        $entries = ApplicationSubmission::readableByEmployer($viewer)
            ->whereKey($items->whereNotIn('kind', ['follow', 'task'])->pluck('id')->all())
            ->get(['id', 'applicant', 'job_title', 'company_name'])->keyBy('id');
        $cards = PipelineEntry::forTeam($viewer, true)->whereKey($follow->pluck('id')->all())
            ->with(['profile:id,display_name', 'listing:id,title', 'company:id,name',
                'submission' => fn ($q) => $q->readableByEmployer($viewer)->select('id', 'applicant')])
            ->get()->keyBy('id');

        return $items->map(function ($item) use ($entries, $cards, $titles) {
            $follow = in_array($item['kind'], ['follow', 'task'], true);
            if ($item['kind'] === 'task') {
                $item['task'] = $titles->get($item['task_id'])?->title;
            }
            $record = ($follow ? $cards : $entries)->get($item['id']);
            if (! $record) {
                return null;
            }

            return $item + [
                'name' => $follow ? $record->candidateName() : $record->applicant['name'],
                'job' => $follow ? $record->listing->title : $record->job_title,
                'company' => $follow ? $record->company->name : $record->company_name,
            ];
        })->filter()->values();
    }
}
