<?php

namespace App\Services;

use App\Enums\NoticeTopic;
use App\Models\FinalistReview;
use App\Models\Interview;
use App\Models\InterviewPreparation;
use App\Models\PipelineEntry;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class RecruitingReminders
{
    public function run(bool $preview = false): int
    {
        $count = 0;
        foreach ([NoticeTopic::InterviewDay, NoticeTopic::InterviewHour, NoticeTopic::InterviewResponse, NoticeTopic::RecruitingFollowUp] as $topic) {
            $due = $this->due($topic);
            if ($preview) {
                $count += $due->count();

                continue;
            }

            $due->select('id')->eachById(function ($row) use ($topic, &$count) {
                $count += DB::transaction(function () use ($topic, $row) {
                    $item = $this->due($topic)->lockForUpdate()->find($row->id);
                    if (! $item) {
                        return 0;
                    }

                    // Process muted windows too. Do not change the invitation age, revision or pipeline order.
                    $item->timestamps = false;
                    $sent = $item instanceof Interview
                        ? $this->interview($item, $topic)
                        : $this->followUp($item);
                    $item->saveOrFail();

                    return $sent;
                }, 3);
            }, 100);
        }

        return $count + $this->finalists($preview) + $this->candidateFollowUps($preview);
    }

    private function candidateFollowUps(bool $preview): int
    {
        $due = InterviewPreparation::whereNull('follow_up_reminded_at')->whereNull('follow_up_done_at')
            ->where('follow_up_at', '<=', now());
        $count = 0;
        $due->clone()->select('id')->eachById(function ($row) use ($due, $preview, &$count) {
            $count += DB::transaction(function () use ($row, $due, $preview) {
                $draft = $due->clone()->lockForUpdate()->find($row->id);
                if (! $draft) {
                    return 0;
                }

                $user = User::find($draft->user_id);
                $topic = NoticeTopic::InterviewFollowUp;
                $eligible = $user && $topic->allowed($user) && Interview::endedFor($user)->whereKey($draft->interview_id)->exists();
                if ($preview) {
                    return (int) $eligible;
                }
                // Consume muted or inaccessible reminders without changing the candidate's edit revision.
                $draft->timestamps = false;
                $draft->follow_up_reminded_at = now();
                $draft->saveOrFail();

                return (int) ($eligible && NoticeCenter::send($user, $topic,
                    'Interview follow-up', 'You scheduled a follow-up. Open your private interview notes to review your next steps.',
                    'interviews.follow-up', ['interview' => $draft->interview_id],
                    "interview-follow-up-{$draft->id}-{$draft->follow_up_version}", ['version' => $draft->follow_up_version]));
            }, 3);
        }, 100);

        return $count;
    }

    private function finalists(bool $preview): int
    {
        $count = 0;
        $due = FinalistReview::pending()->whereNull('reminded_at')->where('due_on', '<=', self::cutoff());
        $due->clone()->select('id')->eachById(function ($row) use ($due, $preview, &$count) {
            $count += DB::transaction(function () use ($due, $row, $preview) {
                $review = $due->clone()->lockForUpdate()->find($row->id);
                if (! $review) {
                    return 0;
                }
                $eligible = $review->canRespond($review->reviewer);
                if ($preview) {
                    return (int) $eligible;
                }
                $review->forceFill(['reminded_at' => now()])->save();

                return (int) ($eligible && $review->notifyReviewer($review->reviewer, true));
            }, 3);
        }, 100);

        return $count;
    }

    private static function cutoff(): string
    {
        $local = now(PipelineEntry::TIMEZONE);

        return ($local->hour < 9 ? $local->subDay() : $local)->toDateString();
    }

    private function due(NoticeTopic $topic): Builder
    {
        if ($topic === NoticeTopic::RecruitingFollowUp) {
            $day = self::cutoff();

            return PipelineEntry::whereNotIn('stage', PipelineEntry::CLOSED)
                ->whereNull('overdue_reminded_at')->whereNotNull('follow_up_on')->whereDate('follow_up_on', '<=', $day)
                ->where(fn ($q) => $q->whereNull('follow_up_reminded_at')->orWhere('follow_up_on', '<', $day));
        }

        return self::window($topic)->whereNull($this->marker($topic));
    }

    private function marker(NoticeTopic $topic): string
    {
        return match ($topic) {
            NoticeTopic::InterviewDay => 'day_reminded_at',
            NoticeTopic::InterviewHour => 'hour_reminded_at',
            NoticeTopic::InterviewResponse => 'response_reminded_at',
        };
    }

    private static function window(NoticeTopic $topic): Builder
    {
        $now = now();
        $query = Interview::where('active_until', '>', $now);
        if ($topic === NoticeTopic::InterviewResponse) {
            return $query->whereIn('status', ['proposed', 'requested'])->where('updated_at', '<=', $now->subDay())
                ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '>', $now));
        }

        // A replacement proposal does not release the original confirmed appointment.
        return $topic === NoticeTopic::InterviewDay
            ? $query->where('starts_at', '>', $now->addHour())->where('starts_at', '<=', $now->addDay())
            : $query->where('starts_at', '>', $now)->where('starts_at', '<=', $now->addHour());
    }

    public static function current(NoticeTopic $topic, User $user, array $parameters, array $context, bool $forDelivery): bool
    {
        if (! $topic->allowed($user)) {
            return false;
        }
        if ($topic === NoticeTopic::RecruitingFollowUp) {
            return PipelineEntry::forTeam($user, true)->whereKey($parameters['entry'])
                ->where(fn ($q) => $q->where('user_id', $user->id)->orWhere('assigned_to', $user->id))
                ->whereNotIn('stage', PipelineEntry::CLOSED)->whereDate('follow_up_on', $context['date'])
                ->whereNotNull($context['overdue'] ? 'overdue_reminded_at' : 'follow_up_reminded_at')
                ->when($forDelivery && ! $context['overdue'], fn ($q) => $q->whereNull('overdue_reminded_at')->whereDate('follow_up_on', self::cutoff()))->exists();
        }

        // A day-before inbox link still opens a live appointment during the last hour.
        $query = $forDelivery || $topic === NoticeTopic::InterviewResponse
            ? self::window($topic)
            : Interview::where('active_until', '>', now());
        $brief = $topic !== NoticeTopic::InterviewResponse && ($context['brief'] ?? false);
        $meeting = ($brief ? $query->assignedTo($user) : $query->visibleTo($user))->find($parameters['interview']);
        if (! $meeting) {
            return false;
        }

        return $topic === NoticeTopic::InterviewResponse
            ? $meeting->revision === $context['revision'] && self::awaitingResponse($meeting)
            : $meeting->starts_at?->timestamp === $context['start'];
    }

    private static function awaitingResponse(Interview $meeting): bool
    {
        return $meeting->status === 'requested' || $meeting->openForBooking() || $meeting->availableSlots() !== [];
    }

    private function interview(Interview $meeting, NoticeTopic $topic): int
    {
        $response = $topic === NoticeTopic::InterviewResponse;
        $field = $this->marker($topic);
        $meeting->$field = now();
        if ($response && ! self::awaitingResponse($meeting)) {
            return 0;
        }

        $context = $response ? ['revision' => $meeting->revision] : ['start' => $meeting->starts_at->timestamp];
        $event = 'interview-'.$meeting->id.'-'.($context['revision'] ?? $context['start']);
        $count = 0;
        $participants = $meeting->application_submission_id
            ? [$meeting->submission->owner, $meeting->submission->candidate]
            : [$meeting->contact->sender, $meeting->contact->profile->user];

        if (! $response && $meeting->interviewer_approved_at) {
            $participants['interviewer'] = $meeting->interviewer?->user;
        }
        foreach (array_filter($participants) as $role => $viewer) {
            $brief = $role === 'interviewer';
            $employer = $viewer->is($participants[0]);
            if ($response && ! $employer && $meeting->status === 'requested') {
                continue;
            }
            if (! $topic->allowed($viewer) || ! ($brief ? Interview::assignedTo($viewer) : Interview::visibleTo($viewer))->whereKey($meeting->id)->exists()) {
                continue;
            }
            [$title,$message] = match (true) {
                ! $response => ['Upcoming interview', 'Your confirmed interview starts '.$meeting->starts_at->setTimezone($meeting->timezone)->format('M j, Y \a\t g:i A T').'. Sign in for meeting details.'],
                $meeting->status === 'requested' => ['New times requested', 'A candidate is waiting for alternative interview times.'],
                $employer => ['Interview invitation unanswered', 'Your proposed times are still awaiting a response. Review the invitation.'],
                default => ['Choose an interview time', 'Review the available times or request another option.'],
            };
            if (NoticeCenter::send($viewer, $topic, $title, $message, $brief ? 'interviews.brief' : 'interviews.show', ['interview' => $meeting->id], $event, $context + ['brief' => $brief])) {
                $count++;
            }
        }

        return $count;
    }

    private function followUp(PipelineEntry $card): int
    {
        $topic = NoticeTopic::RecruitingFollowUp;
        $date = $card->follow_up_on->toDateString();
        $overdue = $date < self::cutoff();
        if ($overdue) {
            $card->overdue_reminded_at = now();
        } else {
            $card->follow_up_reminded_at = now();
        }
        $owner = $card->owner;
        if (! $topic->allowed($owner) || ! PipelineEntry::accessibleTo($owner)->whereKey($card->id)->exists()) {
            return 0;
        }

        $sent = 0;
        foreach (array_filter([$owner, $card->assignee]) as $recipient) {
            if ($recipient->id !== $owner->id && ! PipelineEntry::forTeam($recipient, true)->whereKey($card->id)->exists()) {
                continue;
            }
            $sent += (int) NoticeCenter::send($recipient, $topic, $overdue ? 'Recruiting follow-up overdue' : 'Recruiting follow-up due',
                'Open your recruiting pipeline to review the follow-up for '.$card->follow_up_on->format('M j, Y').'.',
                'employer.pipeline.index', ['entry' => $card->id], 'pipeline-'.$card->id.'-'.$date.($overdue ? '-overdue' : '-due'), compact('date', 'overdue'));
        }

        return $sent;
    }
}
