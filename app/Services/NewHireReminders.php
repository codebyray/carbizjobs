<?php

namespace App\Services;

use App\Enums\NoticeTopic;
use App\Models\NewHire;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class NewHireReminders
{
    public function run(bool $preview): int
    {
        $count = 0;
        // Tasks may fall 90 days either side of the start. Allow for the final overdue
        // reminder, local midnight and daylight saving changes.
        $now = now('UTC')->toImmutable();
        NewHire::ongoing()->whereBetween('check_in_opens_at', [$now->subDays(99), $now->addDays(92)])
            ->where(fn ($q) => $q->whereBetween('check_in_opens_at', [$now->subDays(4), $now->addDays(8)])
                ->orWhereNotNull('follow_ups')
                ->orWhereHas('tasks', fn ($tasks) => $tasks->whereNull('completed_at')))
            ->whereHas('offer', fn ($q) => $q->where('status', 'accepted')->whereNotNull('hired_at')->whereNull('superseded_at'))
            ->with(['offer:id,owner_id,candidate_id,terms', 'tasks:id,job_offer_id,assignee,day_offset,completed_at'])
            ->eachById(function (NewHire $hire) use ($preview, &$count) {
                foreach ([true, false] as $owner) {
                    if (self::summary($hire, $owner)) {
                        $count += (int) $this->send($hire->getKey(), $owner, $preview);
                    }
                }
            });

        return $count;
    }

    private function send(int $id, bool $owner, bool $preview): bool
    {
        return DB::transaction(function () use ($id, $owner, $preview) {
            // Recheck under the same lock used by checklist and start detail edits.
            $hire = NewHire::ongoing()->with(['offer', 'tasks'])->when(! $preview, fn ($q) => $q->lockForUpdate())->find($id);
            if (! $hire || ! ($summary = self::summary($hire, $owner))) {
                return false;
            }
            $user = User::find($owner ? $hire->offer->owner_id : $hire->offer->candidate_id);
            $topic = NoticeTopic::HireReminder;
            if (! $user || ! $topic->allowed($user) || (! $topic->enabled($user, 'mail') && ! $topic->enabled($user, 'inbox'))
                || ! NewHire::visibleTo($user)->whereKey($id)->exists()) {
                return false;
            }

            $event = 'hire-reminder-'.$id.'-'.$summary['day'];
            if ($user->notifications()->where('event_key', NoticeCenter::eventKey($user, $topic, $event))->exists()) {
                return false;
            }

            return $preview || NoticeCenter::send($user, $topic, $summary['title'], $summary['message'],
                'hires.show', ['offer' => $id], $event, ['day' => $summary['day'], 'version' => $hire->version]);
        }, 3);
    }

    public static function current(User $user, int $id, array $notice, bool $forDelivery): bool
    {
        $query = NewHire::visibleTo($user)->whereKey($id);
        if (! $forDelivery) {
            return $query->exists();
        }

        $context = $notice['context'];
        $hire = $query->ongoing()->with(['offer', 'tasks'])->first();
        if (! $hire || $hire->version !== $context['version']) {
            return false;
        }
        $summary = self::summary($hire, $hire->isOwner($user));

        return $summary && $summary['day'] === $context['day'] && $summary['message'] === $notice['message'];
    }

    private static function summary(NewHire $hire, bool $owner): ?array
    {
        $start = $hire->startDay();
        $local = now($start->timezone)->toImmutable();
        if ($local->hour < 9 || $local->hour >= 18) {
            return null;
        }
        $until = (int) $local->startOfDay()->diffInDays($start, false);
        $lines = [];
        $pending = in_array($hire->stage, ['setup', 'changes'], true);
        if ($pending && ! $owner) {
            return null;
        }
        if (in_array($until, [7, 1, 0, -2], true)) {
            if ($pending) {
                $lines[] = $hire->stage === 'changes' ? 'Review the requested correction to the start details.' : 'Share the new hire’s start details.';
            } elseif ($hire->stage === 'review' && ! $owner) {
                $lines[] = 'Review your start details and confirm or request a correction.';
            } elseif ($until > 0) {
                $lines[] = ($owner ? 'A new hire starts ' : 'Your first day is ').($until === 1 ? 'tomorrow.' : 'in one week.');
            } elseif ($hire->stage === 'ready' && ! ($owner ? $hire->employer_confirmed_at : $hire->candidate_confirmed_at)) {
                $lines[] = $owner ? 'Once the new hire starts, confirm their first day.' : 'Once you start work, confirm your first day.';
            }
        }

        $role = $owner ? 'employer' : 'candidate';
        if ($hire->started() && $hire->stage === 'ready' && in_array(-$until, NewHire::FOLLOW_UP_DAYS, true)
            && ($hire->follow_ups[$role][-$until]['remind'] ?? false)) {
            $lines[] = 'Your '.(-$until).'-day follow-up is available.';
        }
        $due = $hire->tasks->filter(fn ($task) => ! $task->completed_at && $task->assignee === $role
            && in_array($until + $task->day_offset, [1, 0, -2, -7], true));
        if ($due->isNotEmpty()) {
            $lines[] = 'Check your incomplete tasks and deadlines.';
        }
        if (! $lines) {
            return null;
        }

        return [
            'title' => $owner ? 'New hire reminder' : 'New job reminder',
            'message' => implode(' ', $lines).' Open the new hire workspace for details.',
            'day' => $local->toDateString(),
        ];
    }
}
