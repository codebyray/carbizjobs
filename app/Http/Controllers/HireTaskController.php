<?php

namespace App\Http\Controllers;

use App\Models\HireChecklist;
use App\Models\HireTask;
use App\Models\NewHire;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class HireTaskController
{
    public function update(Request $request, int $offer, ?int $task = null): RedirectResponse
    {
        return DB::transaction(function () use ($request, $offer, $task) {
            $viewer = $request->user();
            $hire = NewHire::visibleTo($viewer)->ongoing()->with('offer')->lockForUpdate()->findOrFail($offer);
            $owner = $hire->isOwner($viewer);
            $item = $task !== null ? $hire->tasks()->lockForUpdate()->findOrFail($task) : null;
            $back = to_route('hires.show', $offer)->withFragment('checklist');
            if ($request->integer('version') !== $hire->version || ($item && $request->integer('revision') !== $item->revision)) {
                return $back->withErrors(['task' => 'The plan or task changed. Check the latest details before trying again.']);
            }

            $action = $request->validate(['action' => $item ? 'required|in:edit,remove,complete,reopen' : 'required|in:add,apply'])['action'];
            if (in_array($action, ['complete', 'reopen'], true)) {
                abort_unless($item->assignee === ($owner ? 'employer' : 'candidate'), 403);
                $complete = $action === 'complete';
                abort_if($complete === (bool) $item->completed_at, 409);
                $item->completed_due_on = $complete ? $item->dueOn($hire->startDay())->toDateString() : null;
                $item->completed_at = $complete ? now() : null;
                $item->revision++;
                $item->saveOrFail();

                return $back->with('notice', $complete ? 'Task completed.' : 'Task reopened.');
            }

            abort_unless($owner, 403);
            if ($item?->completed_at) {
                return $back->withErrors(['task' => 'The assignee must reopen this task before it can be changed.']);
            }
            if ($action === 'remove') {
                $item->delete();

                return $back->with('notice', 'Task removed.');
            }
            if ($action === 'apply') {
                $template = HireChecklist::availableFor($hire)->lockForUpdate()->findOrFail($request->integer('template'));
                if ($request->integer('template_revision') !== $template->revision) {
                    return $back->withErrors(['template' => 'The template changed. Review it again before adding tasks.']);
                }
                $items = $template->items;
            } else {
                $start = $hire->startDay();
                $fields = $request->validate([
                    'title' => HireTask::RULES['title'],
                    'assignee' => HireTask::RULES['assignee'],
                    'due_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$start->subDays(90)->toDateString(),
                        'before_or_equal:'.$start->addDays(90)->toDateString()],
                ]);
                $due = CarbonImmutable::parse($fields['due_on'], $start->timezone);
                $fields['day_offset'] = (int) $start->diffInDays($due);
                $items = [$fields];
            }

            $titles = $hire->tasks->reject(fn ($row) => $row->is($item))->map(fn ($row) => mb_strtolower($row->title));
            $added = 0;
            foreach ($items as $fields) {
                $title = str($fields['title'])->squish()->toString();
                if ($titles->containsStrict(mb_strtolower($title))) {
                    if ($action === 'apply') {
                        continue;
                    }
                    throw ValidationException::withMessages(['title' => 'That task is already on this checklist.']);
                }
                if ($titles->count() + $added >= HireTask::MAX_PER_HIRE) {
                    throw ValidationException::withMessages(['tasks' => 'A hire can have up to '.HireTask::MAX_PER_HIRE.' tasks.']);
                }
                $row = $item ?? new HireTask;
                $row->title = $title;
                $row->assignee = $fields['assignee'];
                $row->day_offset = $fields['day_offset'];
                $row->revision = ($row->revision ?? 0) + 1;
                $hire->tasks()->save($row);
                $added++;
            }

            return $back->with('notice', $item ? 'Task updated.' : ($added ? $added.' '.str()->plural('task', $added).' added.' : 'All tasks are already on this checklist.'));
        }, 3);
    }
}
