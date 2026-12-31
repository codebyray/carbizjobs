<?php

namespace App\Http\Controllers;

use App\Enums\NoticeTopic;
use App\Models\Interview;
use App\Models\User;
use App\Services\ExternalAvailability;
use App\Services\InterviewManagement;
use App\Services\InterviewTimes;
use App\Services\NoticeCenter;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class InterviewManagementController
{
    public function calendar(Request $request): View
    {
        $data = $request->validate([
            'date' => ['sometimes', 'date_format:Y-m-d', 'after:1900-01-01', 'before:2100-01-01'],
            'zone' => ['sometimes', Rule::in(array_keys(InterviewTimes::zones()))],
        ]);
        $viewer = $request->user();
        $zone = $data['zone'] ?? 'America/New_York';
        $today = CarbonImmutable::today($zone);
        $day = isset($data['date']) ? CarbonImmutable::parse($data['date'], $zone) : $today;
        $first = $day->startOfMonth()->startOfWeek(CarbonImmutable::SUNDAY);
        $until = $day->endOfMonth()->endOfWeek(CarbonImmutable::SATURDAY)->addDay()->startOfDay();
        $range = Interview::where('starts_at', '>=', $first->utc())->where('starts_at', '<', $until->utc());
        $owned = (clone $range)->ownedBy($viewer)
            ->with(['submission', 'contact.profile:id,display_name', 'contact.company:id,name', 'listing:id,title'])->get();
        $assigned = $range->assignedTo($viewer)->with('listing:id,title')->get();
        $assignedIds = $assigned->modelKeys();
        $days = $owned->concat($assigned)->sortBy('starts_at')
            ->groupBy(fn ($meeting) => $meeting->starts_at->setTimezone($zone)->toDateString());
        $agenda = $days->get($day->toDateString(), collect());
        $needsReview = Interview::ownedBy($viewer)->needsAttendance()->count();

        return view('interviews.calendar', compact('day', 'first', 'until', 'zone', 'days', 'today', 'agenda', 'assignedIds', 'needsReview'));
    }

    public function brief(Request $request, int $interview): View
    {
        $meeting = Interview::assignedTo($request->user())->with('listing:id,title')->findOrFail($interview);

        return view('interviews.brief', compact('meeting'));
    }

    public function manage(Request $request, int $interview): RedirectResponse
    {
        $viewer = $request->user();
        $data = $request->validate([
            'action' => 'required|in:notes,attendance,assign,approve,decline',
            'version' => 'required|integer|min:1',
            'revision' => 'required|integer|min:1',
            'preparation' => 'present_if:action,notes|nullable|string|max:4000',
            'attendance' => ['required_if:action,attendance', Rule::in(array_keys(Interview::OUTCOMES))],
            'seat' => 'present_if:action,assign|nullable|integer|min:1',
        ]);
        $calendars = null;
        if ($data['action'] === 'approve') {
            $initial = Interview::visibleTo($viewer)->findOrFail($interview);
            abort_unless($initial->candidateId() === $viewer->id, 403);
            if ($initial->management_revision !== (int) $data['version'] || $initial->revision !== (int) $data['revision']) {
                throw ValidationException::withMessages(['version' => 'The interview changed. Refresh before trying again.']);
            }
            if ($initial->starts_at && $initial->canChange() && $initial->interviewer_id && ! $initial->interviewer_approved_at) {
                $seat = InterviewManagement::recruiters($initial->ownerId(), $initial->listing->employer_id, $initial->candidateId())
                    ->findOrFail($initial->interviewer_id);
                $calendars = ExternalAvailability::load([$seat->user_id], [$initial->starts_at]);
            }
        }
        $message = DB::transaction(function () use ($viewer, $interview, $data, $calendars) {
            $meeting = Interview::visibleTo($viewer)->lockForUpdate()->findOrFail($interview);
            $owner = $meeting->ownerId() === $viewer->id;
            $action = $data['action'];
            abort_unless($owner === in_array($action, ['notes', 'attendance', 'assign'], true), 403);
            if ($meeting->management_revision !== (int) $data['version'] || $meeting->revision !== (int) $data['revision']) {
                throw ValidationException::withMessages(['version' => 'The interview changed. Refresh before trying again.']);
            }

            // Internal edits must not postpone reminders or invalidate scheduling links.
            $meeting->timestamps = false;
            $meeting->management_revision++;
            if ($action === 'notes') {
                $meeting->preparation = $data['preparation'];
                $meeting->saveOrFail();

                return 'Private preparation notes saved.';
            }
            if ($action === 'attendance') {
                if (! $meeting->canRecord() || ($meeting->attendance && $meeting->rounds()->where('id', '>', $meeting->id)->exists())) {
                    throw ValidationException::withMessages(['attendance' => 'Record attendance after the appointment ends and before starting the next round.']);
                }
                if ($meeting->attendance === $data['attendance']) {
                    return 'Attendance unchanged.';
                }
                if ($meeting->scorecards()->whereNotNull('submitted_at')->exists()) {
                    throw ValidationException::withMessages(['attendance' => 'Attendance is locked because feedback was submitted.']);
                }
                $meeting->attendance = $data['attendance'];
                $meeting->recorded_at = now();
                $meeting->saveOrFail();

                if ($meeting->attendance === 'completed' && $meeting->interviewer_approved_at) {
                    $reviewer = $meeting->interviewer?->user;
                    if ($reviewer && Interview::reviewableBy($reviewer)->whereKey($meeting->id)->exists()) {
                        NoticeCenter::send($reviewer, NoticeTopic::Interviews, 'Interview scorecard ready',
                            'Share your interview feedback with the listing owner.', 'interviews.scorecards.show',
                            ['interview' => $meeting->id], 'scorecard-ready-'.$meeting->id, ['requested' => true]);
                    }
                }

                return 'Attendance recorded.';
            }

            abort_unless($meeting->canChange(), 422);
            if ($action === 'assign') {
                $seat = $data['seat'] ? InterviewManagement::seat($meeting, (int) $data['seat']) : null;
                if ($seat && $viewer->messagingPauseUntil()) {
                    abort(403);
                }
                if ($seat?->id === $meeting->interviewer_id) {
                    return 'Interviewer unchanged.';
                }
                InterviewManagement::notifyRemoval($meeting);
                $meeting->interviewer()->associate($seat);
                $meeting->interviewer_approved_at = null;
                $result = $seat ? 'Interviewer proposed' : 'Interviewer removed';
            } else {
                abort_unless($meeting->interviewer_id, 422);
                if ($action === 'approve') {
                    abort_if($meeting->interviewer_approved_at, 422);
                    $seat = InterviewManagement::seat($meeting, $meeting->interviewer_id);
                    abort_if($viewer->messagingPauseUntil(), 403);
                    $person = User::lockForUpdate()->findOrFail($seat->user_id);
                    if ($meeting->starts_at) {
                        InterviewManagement::checkConflict($meeting, $person, $meeting->starts_at);
                        $calendars->ensureFree([$person->id], [$meeting->starts_at], $meeting->duration);
                    }
                    $meeting->interviewer_approved_at = now();
                    $result = 'Interviewer approved';
                } else {
                    InterviewManagement::notifyRemoval($meeting);
                    $result = $meeting->interviewer_approved_at ? 'Interviewer approval withdrawn' : 'Interviewer declined';
                    $meeting->interviewer()->dissociate();
                    $meeting->interviewer_approved_at = null;
                }
            }
            $meeting->saveOrFail();
            $recipient = User::findOrFail($owner ? $meeting->candidateId() : $meeting->ownerId());
            InterviewManagement::notifyChange($meeting, $recipient, $result, assignment: true);
            InterviewManagement::notifyInterviewer($meeting);

            return $result.'.';
        }, 3);

        return to_route('interviews.show', $interview)->with('notice', $message);
    }
}
