<?php

namespace App\Services;

use App\Enums\NoticeTopic;
use App\Models\ContactRequest;
use App\Models\HiringMember;
use App\Models\Interview;
use App\Models\MessageReport;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

final class InterviewManagement
{
    public static function recruiters(int $owner, int $company, int $candidate): Builder
    {
        return HiringMember::recruiters()->where('owner_id', $owner)->where('employer_id', $company)
            ->whereNotIn('user_id', [$candidate, $owner])
            ->whereNotIn('user_id', MessageReport::paused()->select('sender_id'))
            ->whereNotIn('user_id', ContactRequest::where('status', 'blocked')->whereNotNull('sender_id')
                ->whereHas('profile', fn ($p) => $p->where('user_id', $candidate))->select('sender_id'));
    }

    public static function approvedInterviewer(Interview $meeting): ?User
    {
        if (! $meeting->interviewer_approved_at || ! $meeting->interviewer_id) {
            return null;
        }

        return self::recruiters($meeting->ownerId(), $meeting->listing->employer_id, $meeting->candidateId())
            ->find($meeting->interviewer_id)?->user;
    }

    public static function eligibleSeat(Interview $meeting, int $seat): ?HiringMember
    {
        return self::recruiters($meeting->ownerId(), $meeting->listing->employer_id, $meeting->candidateId())
            ->lockForUpdate()->find($seat);
    }

    public static function seat(Interview $meeting, int $seat): HiringMember
    {
        return self::eligibleSeat($meeting, $seat) ?? abort(404);
    }

    public static function checkConflict(Interview $meeting, User $person, CarbonImmutable $time): void
    {
        if (InterviewScheduling::conflicts($meeting, $person, $time)) {
            throw ValidationException::withMessages(['slots' => 'This time conflicts with a confirmed interview. Choose another time.']);
        }
    }

    public static function notifyInterviewer(Interview $meeting): void
    {
        if (! $meeting->interviewer_approved_at || ! $meeting->starts_at) {
            return;
        }

        $person = $meeting->interviewer?->user;
        if ($person && Interview::assignedTo($person)->whereKey($meeting->id)->exists()) {
            NoticeCenter::send($person, NoticeTopic::Interviews, 'Interview assignment confirmed',
                'Open your interview calendar to review the confirmed time and meeting details.',
                'interviews.brief', ['interview' => $meeting->id],
                "brief-{$meeting->id}-{$meeting->revision}-{$meeting->management_revision}",
                ['start' => $meeting->starts_at->toDateTimeString()]);
        }
    }

    public static function notifyRemoval(Interview $meeting): void
    {
        if (! $meeting->starts_at || ! $meeting->interviewer_approved_at) {
            return;
        }

        $person = $meeting->interviewer?->user;
        if ($person && Interview::assignedTo($person)->whereKey($meeting->id)->exists()) {
            NoticeCenter::send($person, NoticeTopic::Interviews, 'Interview assignment ended',
                'An appointment was removed from your interview calendar. Check your schedule for remaining interviews.',
                'interviews.calendar.index', [], "removed-{$meeting->id}-{$meeting->revision}-{$meeting->management_revision}",
                ['seat' => $meeting->interviewer_id]);
        }
    }

    public static function notifyChange(Interview $meeting, User $recipient, string $title, bool $assignment = false): void
    {
        NoticeCenter::send($recipient, NoticeTopic::Interviews, $title, 'Sign in to review your interview schedule.',
            'interviews.show', ['interview' => $meeting->id], "interview-{$meeting->id}-{$meeting->revision}-{$meeting->management_revision}",
            ['revision' => $meeting->revision] + ($assignment ? [
                'seat' => $meeting->interviewer_id, 'approved' => (bool) $meeting->interviewer_approved_at,
            ] : []));
    }
}
