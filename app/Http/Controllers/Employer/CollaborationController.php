<?php

namespace App\Http\Controllers\Employer;

use App\Enums\NoticeTopic;
use App\Events\PortalChanged;
use App\Models\PipelineActivity;
use App\Models\PipelineEntry;
use App\Models\RecruitingTask;
use App\Models\User;
use App\Services\HiringCollaboration;
use App\Services\NoticeCenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class CollaborationController
{
    public function share(Request $request, int $entry): RedirectResponse
    {
        $data = $request->validate([
            'revision' => 'required|integer|min:1',
            'kind' => 'required|in:note,evaluation,task',
            'body' => ['required_unless:kind,task', 'prohibited_if:kind,task', 'string', 'max:3000', 'regex:/[^\s\p{C}]/u'],
            'mentions' => 'sometimes|array|max:20|prohibited_unless:kind,note',
            'mentions.*' => 'required|integer|min:1|distinct',
            'recommendation' => ['required_if:kind,evaluation', 'prohibited_unless:kind,evaluation', Rule::in(array_keys(PipelineActivity::RECOMMENDATIONS))],
            'title' => ['required_if:kind,task', 'prohibited_unless:kind,task', 'string', 'max:180', 'regex:/[^\s\p{C}]/u'],
            'assignee' => 'required_if:kind,task|prohibited_unless:kind,task|integer|min:1',
            'due_on' => ['required_if:kind,task', 'prohibited_unless:kind,task', 'date_format:Y-m-d',
                'after_or_equal:'.now(PipelineEntry::TIMEZONE)->toDateString()],
        ]);

        $actor = $request->user();
        DB::transaction(function () use ($entry, $actor, $data) {
            $card = $this->lock($actor, $entry);
            if ($card->revision !== (int) $data['revision']) {
                throw ValidationException::withMessages(['revision' => 'This record changed. Review the latest activity before sharing again.']);
            }
            if ($data['kind'] !== 'note' && HiringCollaboration::closed($card)) {
                throw ValidationException::withMessages(['kind' => 'Tasks and evaluations require an open pipeline card.']);
            }
            if ($data['kind'] === 'task') {
                $recipient = HiringCollaboration::recipient($card, (int) $data['assignee'], true);
                $task = $card->tasks()->forceCreate([
                    'creator_id' => $actor->id, 'title' => $data['title'], 'due_on' => $data['due_on'],
                    'assignee_id' => $recipient->id,
                ]);
                $task->logChange($actor, 'assigned');
                $this->notifyTask($task, $recipient, $actor);
            } else {
                $activity = $card->activities()->forceCreate([
                    'actor_id' => $actor->id, 'note' => $data['body'], 'team_note' => true,
                    'recommendation' => $data['recommendation'] ?? null,
                ]);
                foreach ($data['mentions'] ?? [] as $id) {
                    abort_if((int) $id === $actor->id, 422);
                    $person = HiringCollaboration::recipient($card, (int) $id, false);
                    $activity->mentions()->attach($person->id);
                    NoticeCenter::send($person, NoticeTopic::HiringTeam, 'You were mentioned in a team note',
                        'Open the candidate record to read the note.', 'employer.pipeline.record',
                        ['id' => $card->id, 'tab' => 'team', 'note' => $activity->id], context: ['mention' => $activity->id]);
                }
            }
            $card->increment('revision');
        }, 3);

        return $this->redirect($entry, match ($data['kind']) {
            'task' => 'Task assigned.', 'evaluation' => 'Evaluation shared with the team.', 'note' => 'Team note shared.',
        });
    }

    public function update(Request $request, int $entry, int $task): RedirectResponse
    {
        $data = $request->validate([
            'revision' => 'required|integer|min:1', 'action' => 'required|in:completed,cancelled,reassigned',
            'assignee' => 'required_if:action,reassigned|prohibited_unless:action,reassigned|integer|min:1',
        ]);
        $actor = $request->user();
        DB::transaction(function () use ($actor, $entry, $task, $data) {
            $card = $this->lock($actor, $entry);
            $item = $card->tasks()->lockForUpdate()->findOrFail($task);
            $action = $data['action'];
            abort_unless($item->canManage($actor, $card) || ($action === 'completed' && $item->assignee_id === $actor->id), 403);
            if ($item->status !== 'open' || $item->revision !== (int) $data['revision']) {
                throw ValidationException::withMessages(['revision' => 'This task changed. Check its current status.']);
            }

            $previous = $item->assignee;
            if ($action === 'reassigned') {
                $person = HiringCollaboration::recipient($card, (int) $data['assignee'], true);
                if ($person->id === $item->assignee_id) {
                    throw ValidationException::withMessages(['assignee' => 'Choose a different teammate.']);
                }
                $item->assignee_id = $person->id;
            } else {
                $item->status = $action;
            }
            $item->revision++;
            $item->saveOrFail();
            $item->logChange($actor, $action);
            PortalChanged::notify($previous);
            if (isset($person)) {
                $this->notifyTask($item, $person, $actor);
            }
        }, 3);

        return $this->redirect($entry, 'Task '.$data['action'].'.');
    }

    private function lock(User $actor, int $entry): PipelineEntry
    {
        $card = PipelineEntry::forTeam($actor, true)->lockForUpdate()->findOrFail($entry);
        if ($actor->id !== $card->user_id) {
            HiringCollaboration::recipient($card, $actor->id, true);
        }

        return $card;
    }

    private function notifyTask(RecruitingTask $task, User $recipient, User $actor): void
    {
        if ($actor->is($recipient) || ! NoticeTopic::HiringTeam->enabled($recipient, 'inbox')) {
            PortalChanged::notify($recipient);
        }
        if (! $actor->is($recipient)) {
            NoticeCenter::send($recipient, NoticeTopic::HiringTeam, 'New hiring task',
                'Open the candidate record to review your task and deadline.', 'employer.pipeline.record',
                ['id' => $task->pipeline_entry_id, 'tab' => 'team'], context: ['task' => $task->id, 'revision' => $task->revision]);
        }
    }

    private function redirect(int $entry, string $message): RedirectResponse
    {
        return to_route('employer.pipeline.record', ['id' => $entry, 'tab' => 'team'])->with('notice', $message);
    }
}
