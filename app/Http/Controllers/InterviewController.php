<?php

namespace App\Http\Controllers;

use App\Enums\HiringStage;
use App\Events\PortalChanged;
use App\Models\ApplicationSubmission;
use App\Models\ContactRequest;
use App\Models\Interview;
use App\Models\InterviewAvailability;
use App\Models\PipelineEntry;
use App\Models\User;
use App\Rules\PublicWebLink;
use App\Services\ExternalAvailability;
use App\Services\HiringFeedback;
use App\Services\InterviewCalendar;
use App\Services\InterviewHistory;
use App\Services\InterviewManagement;
use App\Services\InterviewScheduling;
use App\Services\InterviewTimes;
use App\Services\PipelineProgress;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class InterviewController
{
    public function index(Request $request): View
    {
        $viewer = $request->user();
        $attendance = $request->query('view') === 'attendance';
        abort_if($attendance && ! $viewer->can(['employer-portal', 'jobs.own.view']), 403);
        $past = $attendance || $request->query('view') === 'past';
        $interviews = ($attendance ? Interview::ownedBy($viewer)->needsAttendance() : Interview::visibleTo($viewer))
            ->with(['submission', 'contact.company:id,name', 'contact.profile:id,display_name', 'listing:id,title'])
            ->where('active_until', $past ? '<=' : '>', now())
            ->orderByRaw('coalesce(starts_at, active_until) '.($past ? 'desc' : 'asc'))->latest('id')
            ->paginate(12)->withQueryString();

        $assignments = ! $past && $viewer->can(['employer-portal', 'jobs.own.view'])
            ? Interview::assignedTo($viewer)->with('listing:id,title')->orderBy('starts_at')->limit(5)->get()
            : collect();

        return view('interviews.index', compact('interviews', 'past', 'viewer', 'attendance', 'assignments'));
    }

    public function show(Request $request, int $interview): View
    {
        $viewer = $request->user();
        $meeting = Interview::visibleTo($viewer)->findOrFail($interview);
        $employer = $meeting->ownerId() === $viewer->id;
        $reschedule = $viewer->can('applications.own.update') && $meeting->canRescheduleCancellation();
        $editable = $meeting->canChange() && $viewer->can('applications.own.update');
        $paused = $viewer->messagingPauseUntil();

        $rounds = $meeting->rounds()->visibleTo($viewer)->orderBy('id')->get();
        $seats = $employer && $editable ? InterviewManagement::recruiters($viewer->id, $meeting->listing->employer_id, $meeting->candidateId())
            ->with('user:id,name')->get() : collect();

        $scored = $employer && $meeting->attendance === 'completed' && $meeting->scorecards()->whereNotNull('submitted_at')->exists();
        $canContinue = $employer && ! $meeting->submission?->hired_at && $meeting->attendance === 'completed' && $meeting->is($rounds->last())
            && ($meeting->application_submission_id || ($meeting->pipeline_entry_id && PipelineEntry::accessibleTo($viewer)
                ->whereKey($meeting->pipeline_entry_id)->whereNotIn('stage', PipelineEntry::CLOSED)->exists()));

        $settings = InterviewAvailability::find($viewer->id);
        $slots = $meeting->availableSlots();
        $choices = [];
        $calendarError = null;
        if ($slots) {
            $interviewer = InterviewManagement::approvedInterviewer($meeting);
            $participants = array_filter([$meeting->ownerId(), $employer ? null : $viewer->id, $interviewer?->id]);
            if ($meeting->openForBooking()) {
                $slots = InterviewScheduling::choices($meeting, $employer ? $viewer : User::findOrFail($meeting->ownerId()),
                    $employer ? null : $viewer, $interviewer);
            }
            try {
                $filtered = ExternalAvailability::load($participants, $slots)->filter($participants, $slots, $meeting->duration);
                if ($slots && ! $filtered) {
                    $calendarError = $employer ? 'No times remain available. Offer new times below.' : 'No times fit your schedule. Try again later or request new times below.';
                }
                $slots = $filtered;
            } catch (ValidationException $e) {
                $calendarError = $e->getMessage();
                $slots = [];
            }
            if ($meeting->booking_until) {
                $choices = $slots;
                $slots = [];
            }
        }

        $business = null;
        $interviewerProfile = null;
        if (! $employer && $meeting->listing && ! $meeting->listing->is_confidential
            && $meeting->listing->employer?->user_id === $meeting->ownerId()
            && $meeting->companyName() === $meeting->listing->employer->name) {
            $business = $meeting->listing->employer->load(['ownerIdentity', 'currentVerification']);
            if ($meeting->interviewer_id) {
                $interviewerProfile = $business->authorizedRecruiters()->forRecipient($viewer->id)->where('hiring_member_id', $meeting->interviewer_id)->first();
            }
        }

        $feedback = ! $employer && $meeting->starts_at && ! $meeting->active_until->isFuture() && $meeting->status === 'confirmed'
            ? HiringFeedback::prompt($viewer, $meeting->job_listing_id) : null;

        return view('interviews.show', compact('feedback', 'business', 'interviewerProfile', 'slots', 'calendarError', 'reschedule', 'settings', 'choices', 'meeting', 'employer', 'editable', 'paused', 'rounds', 'seats', 'scored', 'canContinue'));
    }

    private function options(User $owner, int $company, int $candidate, ?Interview $previous): array
    {
        return [
            'settings' => InterviewAvailability::find($owner->id),
            'previous' => $previous, 'round' => Interview::nextRound($previous),
            'seats' => InterviewManagement::recruiters($owner->id, $company, $candidate)->with('user:id,name')->get(),
        ];
    }

    public function create(Request $request, int $entry): View|RedirectResponse
    {
        $owner = $request->user();
        $card = PipelineEntry::accessibleTo($owner)->findOrFail($entry);
        $existing = Interview::visibleTo($owner)->where('pipeline_entry_id', $entry)->where('active_until', '>', now())->first();
        if ($existing) {
            return to_route('interviews.show', $existing);
        }
        $contact = $this->connection($owner, $card);
        $scheduled = Interview::visibleTo($owner)->forCandidate($contact->profile->user_id)
            ->where('job_listing_id', $card->job_listing_id)->where('active_until', '>', now())->first();
        if ($scheduled) {
            return to_route('interviews.show', $scheduled);
        }
        $paused = $owner->messagingPauseUntil();
        $previous = Interview::where('contact_request_id', $contact->id)
            ->where('job_listing_id', $card->job_listing_id)->latest('id')->first();
        abort_if($previous?->status === 'cancelled' && ! $previous->canRescheduleCancellation(), 404);
        if ($previous?->canRecord() && ! $previous->attendance) {
            return to_route('interviews.show', $previous)->with('notice', 'Record attendance before scheduling another interview.');
        }

        return view('interviews.create', $this->options($owner, $card->employer_id, $contact->profile->user_id, $previous) + [
            'name' => $card->profile->display_name, 'position' => $card->listing->title, 'company' => $card->company->name,
            'back' => route('employer.pipeline.index', ['listing' => $card->job_listing_id]),
            'action' => route('interviews.store', $card), 'contact' => $contact, 'paused' => $paused,
        ]);
    }

    public function createForApplication(Request $request, int $entry): View|RedirectResponse
    {
        $owner = $request->user();
        $submission = ApplicationSubmission::receivedBy($owner)->interviewEligible()->whereNull('hired_at')->findOrFail($entry);
        $existing = Interview::visibleTo($owner)->forCandidate($submission->user_id)
            ->where('job_listing_id', $submission->job_listing_id)->where('active_until', '>', now())->first();
        if ($existing) {
            return to_route('interviews.show', $existing);
        }

        $last = $submission->latestInterview;
        abort_if($last?->status === 'cancelled' && ! $last->canRescheduleCancellation(), 404);
        abort_if($last && ! $last->canRetry() && $last->attendance !== 'completed', 404);

        return view('interviews.create', $this->options($owner, $submission->listing->employer_id, $submission->user_id, $last) + [
            'name' => $submission->applicant['name'], 'position' => $submission->job_title, 'company' => $submission->company_name,
            'back' => route('employer.applicants.index', ['application' => $entry]),
            'action' => route('interviews.application.store', $entry), 'contact' => null,
            'format' => Interview::nextRound($last) === 1 ? $submission->interviewFormat() : null, 'paused' => null,
        ]);
    }

    public function storeForApplication(Request $request, int $entry): RedirectResponse
    {
        $preview = ApplicationSubmission::receivedBy($request->user())->interviewEligible()->whereNull('hired_at')->findOrFail($entry);
        $data = $this->details($request, Interview::nextRound($preview->latestInterview) === 1 ? $preview->interviewFormat() : null, true);
        $calendars = ExternalAvailability::load([$request->user()->id], $data['slots'] ?? null);
        $meeting = DB::transaction(function () use ($request, $entry, $data, $calendars) {
            $owner = User::lockForUpdate()->findOrFail($request->user()->id);
            $submission = ApplicationSubmission::receivedBy($owner)->interviewEligible()->whereNull('hired_at')->lockForUpdate()->findOrFail($entry);
            $last = $submission->latestInterview;
            if ($last?->status === 'cancelled' && (int) $request->input('previous') !== $last->id) {
                throw ValidationException::withMessages(['slots' => 'This appointment was cancelled. Open Reschedule interview to send new options.']);
            }
            if ($last && ! $last->canRetry() && $last->attendance !== 'completed') {
                throw ValidationException::withMessages(['slots' => 'This invitation already has an interview. Review it under Interviews.']);
            }
            if (Interview::nextRound($last) === 1 && $submission->interviewFormat() !== $data['format']) {
                throw ValidationException::withMessages(['format' => 'The interview format changed. Review the invitation and try again.']);
            }
            $meeting = new Interview;
            $meeting->submission()->associate($submission);
            $meeting->job_listing_id = $submission->job_listing_id;

            return $this->schedule($meeting, $owner, $submission->candidate, $data, $calendars);
        }, 3);

        return to_route('interviews.show', $meeting)->with('notice', 'Interview times sent.');
    }

    private function connection(User $owner, PipelineEntry $card): ContactRequest
    {
        abort_if(in_array($card->stage, [HiringStage::Hired, HiringStage::Rejected], true), 404);

        return ContactRequest::conversationsFor($owner)->where('sender_id', $owner->id)
            ->where('employer_id', $card->employer_id)->where('candidate_profile_id', $card->candidate_profile_id)
            ->latest('id')->firstOrFail();
    }

    private function details(Request $request, ?string $format = null, bool $application = false): array
    {
        $data = $request->validate([
            'contact' => $application ? 'prohibited' : 'required|integer',
            'previous' => 'nullable|integer|min:1',
            'round_type' => ['sometimes', 'required', Rule::in(array_keys(Interview::TYPES))],
            'seat' => 'nullable|integer|min:1',
            'preparation' => 'nullable|string|max:4000',
            'format' => ['required', Rule::in($format ? [$format] : array_keys(Interview::FORMATS))],
            'location' => ['bail', 'required', 'string', 'max:1000', 'not_regex:/[\x00-\x1f\x7f]/', Rule::when($request->input('format') === 'video', ['url:https', new PublicWebLink])],
            'duration' => ['required', 'integer', Rule::in(Interview::DURATIONS)],
            'mode' => 'sometimes|in:manual,availability',
            'timezone' => ['exclude_if:mode,availability', 'required', Rule::in(array_keys(InterviewTimes::zones()))],
        ]);
        if (($data['mode'] ?? 'manual') === 'manual') {
            $data['slots'] = $this->times($request, $data['timezone']);
        }

        return $data;
    }

    public function store(Request $request, int $entry): RedirectResponse
    {
        $data = $this->details($request);
        $calendars = ExternalAvailability::load([$request->user()->id], $data['slots'] ?? null);
        $meeting = DB::transaction(function () use ($request, $entry, $data, $calendars) {
            $owner = User::lockForUpdate()->findOrFail($request->user()->id);
            $card = PipelineEntry::accessibleTo($owner)->lockForUpdate()->findOrFail($entry);
            $contact = $this->connection($owner, $card);
            abort_unless($contact->id === (int) $data['contact'], 404);
            ContactRequest::conversationsFor($owner)->lockForUpdate()->findOrFail($contact->id);
            $this->checkSending($owner);
            $meeting = new Interview;
            $meeting->pipeline_entry_id = $card->id;
            $meeting->contact_request_id = $contact->id;
            $meeting->job_listing_id = $card->job_listing_id;

            return $this->schedule($meeting, $owner, $contact->profile->user, $data, $calendars);
        });

        return to_route('interviews.show', $meeting)->with('notice', 'Interview invitation sent.');
    }

    private function schedule(Interview $meeting, User $owner, User $candidate, array $data, ExternalAvailability $calendars): Interview
    {
        // Both entry points serialize on the owner and share one active appointment per job and applicant.
        if (Interview::visibleTo($owner)->forCandidate($candidate->id)
            ->where('job_listing_id', $meeting->job_listing_id)->where('active_until', '>', now())->exists()) {
            throw ValidationException::withMessages(['slots' => 'This position already has an active interview. Open Interviews to change it.']);
        }
        $last = $meeting->rounds()->latest('id')->lockForUpdate()->first();
        if ($last?->status === 'cancelled' && ! $last->canRescheduleCancellation()) {
            throw ValidationException::withMessages(['previous' => 'This interview is no longer available for rescheduling.']);
        }
        if (($last?->canRecord() && ! $last->attendance) ||
            (($last?->attendance === 'completed' || isset($data['previous'])) && (int) ($data['previous'] ?? 0) !== $last?->id)) {
            throw ValidationException::withMessages(['previous' => 'Review the latest round before offering new times.']);
        }
        $meeting->round_number = Interview::nextRound($last);
        $meeting->round_type = $data['round_type'] ?? 'general';
        $meeting->preparation = $data['preparation'] ?? null;
        if (isset($data['seat'])) {
            $meeting->interviewer()->associate(InterviewManagement::seat($meeting, $data['seat']));
        }
        $meeting->timezone = $data['timezone'] ?? InterviewAvailability::find($owner->id)?->timezone;
        $meeting->duration = $data['duration'];
        $meeting->format = $data['format'];
        $meeting->location = $data['location'];
        $this->offer($meeting, $owner, $data['slots'] ?? null, $calendars);
        $meeting->saveOrFail();
        InterviewHistory::record($meeting, 'propose');
        InterviewManagement::notifyChange($meeting, $candidate, $last?->status === 'cancelled' ? 'Interview rescheduling invitation' : 'New interview invitation');

        return $meeting;
    }

    public function update(Request $request, int $interview): RedirectResponse
    {
        $viewer = $request->user();
        abort_unless($viewer->can('applications.own.update'), 403);
        $data = $request->validate([
            'action' => 'required|in:confirm,request,offer,decline,cancel',
            'revision' => 'required|integer|min:1',
            'slot' => 'required_if:action,confirm|integer|min:0',
            'mode' => 'sometimes|in:manual,availability',
        ]);
        $initial = Interview::visibleTo($viewer)->findOrFail($interview);
        $employer = $initial->ownerId() === $viewer->id;
        $action = $data['action'];
        abort_unless(in_array($action, $employer ? ['offer', 'cancel'] : ['confirm', 'decline', 'request', 'cancel'], true), 403);

        // Resolve relationships before starting a repeatable-read transaction. The first
        // database operation must lock all calendars before reading competing bookings.
        $participants = array_filter([$initial->ownerId(), $initial->candidateId(), $initial->interviewer?->user_id]);
        $slots = null;
        $calendars = null;
        if (in_array($action, ['offer', 'confirm'], true)) {
            if (! $initial->canChange() || $initial->revision !== (int) $data['revision']) {
                throw ValidationException::withMessages(['revision' => 'This interview changed or expired. Refresh the schedule before trying again.']);
            }
            $hosts = array_filter([$initial->ownerId(), InterviewManagement::approvedInterviewer($initial)?->id]);
            if ($action === 'offer') {
                $slots = ($data['mode'] ?? 'manual') === 'availability' ? null : $this->times($request, $initial->timezone);
                $calendars = ExternalAvailability::load($hosts, $slots);
            } else {
                $time = $initial->availableSlots()[(int) $data['slot']] ?? null;
                $calendars = ExternalAvailability::load([...$hosts, $viewer->id], $time ? [$time] : []);
            }
        }
        $title = DB::transaction(function () use ($viewer, $initial, $action, $data, $slots, $calendars, $employer, $participants) {
            $people = User::whereIn('id', $participants)
                ->orderBy('id')->lockForUpdate()->get();
            if ($initial->application_submission_id) {
                ApplicationSubmission::interviewEligible()->lockForUpdate()->findOrFail($initial->application_submission_id);
            } else {
                ContactRequest::conversationsFor($viewer)->lockForUpdate()->findOrFail($initial->contact_request_id);
            }
            $meeting = Interview::visibleTo($viewer)->lockForUpdate()->findOrFail($initial->id);
            $retry = $action === 'request' && ! $meeting->reschedule_requested_at && $meeting->canRescheduleCancellation();
            if ((! $meeting->canChange() && ! $retry) || $meeting->revision !== (int) $data['revision']
                || $meeting->interviewer_id !== $initial->interviewer_id) {
                throw ValidationException::withMessages(['revision' => 'This interview changed or expired. Refresh the schedule before trying again.']);
            }
            $owner = $people->findOrFail($meeting->ownerId());
            $candidate = $people->findOrFail($meeting->candidateId());
            if (! in_array($action, ['cancel', 'decline'], true)) {
                $this->checkSending($employer ? $owner : $candidate);
            }
            if ($action === 'offer') {
                $this->offer($meeting, $owner, $slots, $calendars);
                $title = 'New interview times offered';
            } elseif ($action === 'confirm') {
                $interviewer = null;
                if ($meeting->interviewer_approved_at && $meeting->interviewer_id) {
                    $seat = InterviewManagement::eligibleSeat($meeting, $meeting->interviewer_id);
                    if ($seat) {
                        $interviewer = $people->findOrFail($seat->user_id);
                    } else {
                        // A lost seat must never prevent the candidate from confirming with the owner.
                        $meeting->interviewer()->dissociate();
                        $meeting->interviewer_approved_at = null;
                    }
                }
                $choices = $meeting->booking_until
                    ? InterviewScheduling::choices($meeting, $owner, $candidate, $interviewer)
                    : $meeting->availableSlots();
                $time = $choices[(int) $data['slot']] ?? null;
                if (! $time) {
                    throw ValidationException::withMessages(['slot' => 'That time is unavailable. Choose another time or request new options.']);
                }
                if (! $meeting->booking_until) {
                    foreach (array_filter([$owner, $candidate, $interviewer]) as $person) {
                        InterviewManagement::checkConflict($meeting, $person, $time);
                    }
                }
                $calendars->ensureFree(array_filter([$owner->id, $candidate->id, $interviewer?->id]), [$time], $meeting->duration);
                $meeting->booking_until = null;
                $title = $meeting->starts_at ? 'Interview rescheduled' : 'Interview confirmed';
                $meeting->starts_at = $time;
                $meeting->active_until = $time->addMinutes($meeting->duration);
                $meeting->day_reminded_at = $meeting->hour_reminded_at = null;
                $meeting->status = 'confirmed';
                $meeting->slots = [];
            } elseif ($action === 'request') {
                abort_if($meeting->status === 'requested', 422);
                if ($retry) {
                    // Keep the cancelled time released and retain the original calendar history.
                    $meeting->reschedule_requested_at = now();
                    $title = 'Interview reschedule requested';
                } else {
                    $meeting->status = 'requested';
                    $title = 'New interview times requested';
                }
            } else {
                abort_if(($action === 'decline' && $meeting->starts_at) || ($action === 'cancel' && ! $employer && ! $meeting->starts_at), 422);
                InterviewManagement::notifyRemoval($meeting);
                $meeting->status = $action === 'decline' ? 'declined' : 'cancelled';
                $meeting->active_until = now();
                $title = 'Interview '.$meeting->status;
            }
            $meeting->response_reminded_at = null;
            $meeting->revision++;
            $meeting->saveOrFail();
            InterviewHistory::record($meeting, $action);
            InterviewManagement::notifyChange($meeting, $employer ? $candidate : $owner, $title);
            PortalChanged::notify($viewer);
            if ($action === 'confirm') {
                PipelineProgress::confirmed($meeting);
                InterviewManagement::notifyInterviewer($meeting);
            }

            return $title;
        }, 3);

        return to_route('interviews.show', $interview)->with('notice', $title.'.');
    }

    private function times(Request $request, string $zone): array
    {
        $data = $request->validate([
            'slots' => 'required|array|list|min:1|max:3',
            'slots.0' => 'required',
            'slots.*' => ['nullable', 'date_format:Y-m-d\TH:i', 'distinct'],
        ], ['slots.0.required' => 'Enter the first interview time.', 'slots.*.distinct' => 'Choose different interview times.']);

        return InterviewTimes::parse($data['slots'], $zone);
    }

    private function checkSending(User $viewer): void
    {
        if ($viewer->messagingPauseUntil()) {
            throw ValidationException::withMessages(['action' => 'Sending is temporarily paused. Check Messages for details.']);
        }
    }

    private function offer(Interview $meeting, User $owner, ?array $slots, ExternalAvailability $calendars): void
    {
        $hosts = array_filter([$owner->id, InterviewManagement::approvedInterviewer($meeting)?->id]);
        if ($slots === null) {
            InterviewScheduling::invite($meeting, $owner, $calendars, $hosts);

            return;
        }

        $meeting->booking_until = null;
        $times = array_map(fn ($slot) => CarbonImmutable::parse($slot, 'UTC'), $slots);
        foreach ($times as $time) {
            if ($meeting->starts_at?->equalTo($time)) {
                throw ValidationException::withMessages(['slots' => 'Choose a different time from the confirmed appointment.']);
            }
            InterviewManagement::checkConflict($meeting, $owner, $time);
        }
        $calendars->ensureFree($hosts, $times, $meeting->duration);
        $meeting->slots = $slots;
        $meeting->status = 'proposed';
        // Keep a confirmed time reserved until its replacement is accepted.
        if (! $meeting->starts_at) {
            $meeting->active_until = end($slots);
        }
    }

    public function calendar(Request $request, int $interview): Response
    {
        $meeting = Interview::visibleTo($request->user())->whereNotNull('starts_at')->where('active_until', '>', now())->findOrFail($interview);

        return response(InterviewCalendar::render($meeting), 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="interview-'.$meeting->id.'.ics"',
        ]);
    }
}
