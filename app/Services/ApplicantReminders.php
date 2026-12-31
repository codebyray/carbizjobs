<?php

namespace App\Services;

use App\Enums\NoticeTopic;
use App\Models\PipelineEntry;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

final class ApplicantReminders
{
    public function __construct(private EmployerActions $actions) {}

    public static function week(): string
    {
        return CarbonImmutable::now(PipelineEntry::TIMEZONE)->startOfWeek(CarbonInterface::MONDAY)->toDateString();
    }

    public function summary(User $viewer): ?string
    {
        $tasks = $this->actions->applicationTasks($viewer);
        if ($tasks->isEmpty()) {
            return null;
        }

        $counts = $tasks->countBy('kind');
        $overdue = $tasks->where('due', '<=', now())->count();

        return sprintf('%d outstanding · %d overdue. Reviews: %d · Responses: %d · Scheduling: %d · Decisions: %d.',
            $tasks->count(), $overdue, $counts->get('review'), $counts->get('response'), $counts->get('schedule'), $counts->get('decision'));
    }

    public function weekly(User $viewer): array
    {
        $message = $this->summary($viewer);
        if (! $message) {
            return [];
        }

        $week = self::week();

        return [[
            'topic' => NoticeTopic::RecruitingDigest, 'title' => 'Your weekly Quick Apply summary',
            'message' => $message, 'route' => 'employer.actions.index', 'parameters' => [],
            'event' => 'week-'.$week, 'context' => compact('week'),
        ]];
    }

    public function daily(User $viewer, ?int $application = null): array
    {
        $tasks = $this->actions->applicationTasks($viewer, $application, unansweredOnly: true)->whereIn('kind', ['review', 'response']);
        $ids = $tasks->where('kind', 'review')->where('owned', true)->where('shared', true)->pluck('id');
        $assignments = $this->assignments($viewer, $ids);
        $responseDays = $viewer->recruiting_deadlines['response'] ?? EmployerActions::DEFAULTS['response'];
        $notices = [];

        foreach ($tasks as $task) {
            $id = $task['id'];
            $assignment = $assignments->get($id);
            if ($assignment) {
                // Escalation and the owner's response deadline are independent of recruiter preferences.
                $days = $assignment->assignee->recruiting_deadlines['review'] ?? EmployerActions::DEFAULTS['review'];
                $assigned = CarbonImmutable::parse($assignment->assigned_at ?? $assignment->created_at);
                if (! $task['since']->addDays($days)->max($assigned)->addHours(24)->isFuture()) {
                    $notices[] = $this->notice($id, NoticeTopic::RecruitingEscalation,
                        "escalate-$id-$assignment->id-$assignment->assignment_id",
                        'Assigned review overdue',
                        'An assigned Quick Apply application still needs review. Check in with your recruiter or review it yourself.');
                }
            }

            // If both personal deadlines passed, only send the response reminder.
            if ($task['owned'] && ! $task['since']->addDays($responseDays)->isFuture()) {
                $notices[] = $this->notice($id, NoticeTopic::ApplicantReminder,
                    "response-$id-".($task['reply'] ?? 0),
                    $task['reply'] ? 'Candidate reply awaiting review' : 'Applicant awaiting a response',
                    'Your response deadline has passed. Open the application to decide how to follow up.');
            } elseif ($task['kind'] === 'review' && ! $assignment && ! $task['due']->isFuture()) {
                $notices[] = $this->notice($id, NoticeTopic::ApplicantReminder,
                    "review-$id", 'Application review overdue',
                    'A Quick Apply application has passed your review deadline. Open it to review the submission.');
            }
        }

        return $notices;
    }

    private function notice(int $id, NoticeTopic $topic, string $event, string $title, string $message): array
    {
        return compact('topic', 'title', 'message', 'event') + [
            'route' => 'employer.applicants.index', 'parameters' => ['application' => $id],
            'context' => compact('event'),
        ];
    }

    public function current(User $viewer, NoticeTopic $topic, int $application, string $event): bool
    {
        if (! $topic->allowed($viewer)) {
            return false;
        }

        foreach ($this->daily($viewer, $application) as $notice) {
            if ($notice['topic'] === $topic && $notice['event'] === $event) {
                return true;
            }
        }

        return false;
    }

    private function assignments(User $owner, Collection $ids): Collection
    {
        if ($ids->isEmpty()) {
            return collect();
        }

        $assignment = fn ($q) => $q->where('assignment', true);

        return PipelineEntry::accessibleTo($owner)->whereIntegerInRaw('application_submission_id', $ids)
            ->whereNotNull('assigned_to')
            ->whereHas('submission', fn ($q) => $q->whereColumn('application_submissions.user_id', '!=', 'pipeline_entries.assigned_to'))
            ->whereHas('company.hiringMembers', fn ($q) => $q->recruiters()
                ->whereColumn('hiring_members.owner_id', 'pipeline_entries.user_id')
                ->whereColumn('hiring_members.user_id', 'pipeline_entries.assigned_to'))
            ->with('assignee:id,recruiting_deadlines')
            ->withMax(['activities as assigned_at' => $assignment], 'created_at')
            ->withMax(['activities as assignment_id' => $assignment], 'id')
            ->get()->keyBy('application_submission_id');
    }
}
