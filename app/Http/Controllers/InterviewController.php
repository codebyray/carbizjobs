<?php

namespace App\Http\Controllers;

use App\Enums\HiringStage;
use App\Enums\NoticeTopic;
use App\Models\ApplicationSubmission;
use App\Models\ContactRequest;
use App\Models\Interview;
use App\Models\PipelineEntry;
use App\Models\User;
use App\Rules\PublicWebLink;
use App\Services\InterviewCalendar;
use App\Services\InterviewTimes;
use App\Services\NoticeCenter;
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
        $past = $request->query('view') === 'past';
        $interviews = Interview::visibleTo($viewer)
            ->with(['submission', 'contact.company:id,name', 'contact.profile:id,display_name', 'listing:id,title'])
            ->where('active_until', $past ? '<=' : '>', now())
            ->orderByRaw('coalesce(starts_at, active_until) '.($past ? 'desc' : 'asc'))->latest('id')
            ->paginate(12)->withQueryString();

        return view('interviews.index', compact('interviews', 'past', 'viewer'));
    }

    public function show(Request $request, int $interview): View
    {
        $viewer = $request->user();
        $meeting = Interview::visibleTo($viewer)->findOrFail($interview);
        $employer = $meeting->ownerId() === $viewer->id;
        $editable = $meeting->canChange() && $viewer->can('applications.own.update');
        $paused = $viewer->messagingPauseUntil();

        return view('interviews.show', compact('meeting', 'employer', 'editable', 'paused'));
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

        return view('interviews.create', [
            'name' => $card->profile->display_name, 'position' => $card->listing->title, 'company' => $card->company->name,
            'back' => route('employer.pipeline.index', ['listing' => $card->job_listing_id]),
            'action' => route('interviews.store', $card), 'contact' => $contact, 'paused' => $paused,
        ]);
    }

    public function createForApplication(Request $request, int $entry): View|RedirectResponse
    {
        $owner = $request->user();
        $submission = ApplicationSubmission::receivedBy($owner)->interviewEligible()->findOrFail($entry);
        $existing = Interview::visibleTo($owner)->forCandidate($submission->user_id)
            ->where('job_listing_id', $submission->job_listing_id)->where('active_until', '>', now())->first();
        if ($existing) {
            return to_route('interviews.show', $existing);
        }

        abort_if($submission->latestInterview && ! $submission->latestInterview->canRetry(), 404);

        return view('interviews.create', [
            'name' => $submission->applicant['name'], 'position' => $submission->job_title, 'company' => $submission->company_name,
            'back' => route('employer.applicants.index', ['application' => $entry]),
            'action' => route('interviews.application.store', $entry), 'contact' => null,
            'format' => $submission->interviewFormat(), 'paused' => null,
        ]);
    }

    public function storeForApplication(Request $request, int $entry): RedirectResponse
    {
        $meeting = DB::transaction(function () use ($request, $entry) {
            $owner = User::lockForUpdate()->findOrFail($request->user()->id);
            $submission = ApplicationSubmission::receivedBy($owner)->interviewEligible()->lockForUpdate()->findOrFail($entry);
            $last = $submission->latestInterview;
            if ($last && ! $last->canRetry()) {
                throw ValidationException::withMessages(['slots' => 'This invitation already has an interview. Review it under Interviews.']);
            }
            $data = $this->details($request, $submission->interviewFormat());
            $meeting = new Interview;
            $meeting->submission()->associate($submission);
            $meeting->job_listing_id = $submission->job_listing_id;

            return $this->schedule($meeting, $owner, $submission->candidate, $data);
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

    private function details(Request $request, ?string $format = null): array
    {
        $data = $request->validate([
            'contact' => $format ? 'prohibited' : 'required|integer',
            'format' => ['required', Rule::in($format ? [$format] : array_keys(Interview::FORMATS))],
            'location' => ['bail', 'required', 'string', 'max:1000', 'not_regex:/[\x00-\x1f\x7f]/', Rule::when($request->input('format') === 'video', ['url:https', new PublicWebLink])],
            'duration' => ['required', 'integer', Rule::in(Interview::DURATIONS)],
            'timezone' => ['required', Rule::in(array_keys(InterviewTimes::zones()))],
        ]);
        $data['slots'] = $this->times($request, $data['timezone']);

        return $data;
    }

    public function store(Request $request, int $entry): RedirectResponse
    {
        $data = $this->details($request);
        $meeting = DB::transaction(function () use ($request, $entry, $data) {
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

            return $this->schedule($meeting, $owner, $contact->profile->user, $data);
        });

        return to_route('interviews.show', $meeting)->with('notice', 'Interview invitation sent.');
    }

    private function schedule(Interview $meeting, User $owner, User $candidate, array $data): Interview
    {
        // Both entry points serialize on the owner and share one active appointment per job and applicant.
        if (Interview::visibleTo($owner)->forCandidate($candidate->id)
            ->where('job_listing_id', $meeting->job_listing_id)->where('active_until', '>', now())->exists()) {
            throw ValidationException::withMessages(['slots' => 'This position already has an active interview. Open Interviews to change it.']);
        }
        $meeting->timezone = $data['timezone'];
        $meeting->duration = $data['duration'];
        $meeting->format = $data['format'];
        $meeting->location = $data['location'];
        $this->offer($meeting, $owner, $data['slots']);
        $meeting->saveOrFail();
        $this->notify($meeting, $candidate, 'New interview invitation');

        return $meeting;
    }

    public function update(Request $request, int $interview): RedirectResponse
    {
        $viewer = $request->user();
        abort_unless($viewer->can('applications.own.update'), 403);
        $data = $request->validate([
            'action' => 'required|in:confirm,request,offer,decline,cancel',
            'revision' => 'required|integer|min:1',
            'slot' => 'required_if:action,confirm|integer|between:0,2',
        ]);
        $initial = Interview::visibleTo($viewer)->findOrFail($interview);
        $employer = $initial->ownerId() === $viewer->id;
        $action = $data['action'];
        abort_unless(in_array($action, $employer ? ['offer', 'cancel'] : ['confirm', 'decline', 'request', 'cancel'], true), 403);

        $title = DB::transaction(function () use ($viewer, $initial, $action, $data, $request, $employer) {
            // Lock both calendars in a consistent order, even for different positions.
            $people = User::whereIn('id', [$initial->ownerId(), $initial->candidateId()])
                ->orderBy('id')->lockForUpdate()->get();
            if ($initial->application_submission_id) {
                ApplicationSubmission::interviewEligible()->lockForUpdate()->findOrFail($initial->application_submission_id);
            } else {
                ContactRequest::conversationsFor($viewer)->lockForUpdate()->findOrFail($initial->contact_request_id);
            }
            $meeting = Interview::visibleTo($viewer)->lockForUpdate()->findOrFail($initial->id);
            if (! $meeting->canChange() || $meeting->revision !== (int) $data['revision']) {
                throw ValidationException::withMessages(['revision' => 'This interview changed or expired. Refresh the schedule before trying again.']);
            }
            $owner = $people->findOrFail($meeting->ownerId());
            $candidate = $people->findOrFail($meeting->candidateId());
            if (! in_array($action, ['cancel', 'decline'], true)) {
                $this->checkSending($employer ? $owner : $candidate);
            }
            if ($action === 'offer') {
                $this->offer($meeting, $owner, $this->times($request, $meeting->timezone));
                $title = 'New interview times offered';
            } elseif ($action === 'confirm') {
                $time = $meeting->availableSlots()[(int) $data['slot']] ?? null;
                if (! $time) {
                    throw ValidationException::withMessages(['slot' => 'Choose an available interview time.']);
                }
                $this->checkConflict($meeting, $owner, $time);
                $this->checkConflict($meeting, $candidate, $time);
                $title = $meeting->starts_at ? 'Interview rescheduled' : 'Interview confirmed';
                $meeting->starts_at = $time;
                $meeting->active_until = $time->addMinutes($meeting->duration);
                $meeting->day_reminded_at = $meeting->hour_reminded_at = null;
                $meeting->status = 'confirmed';
                $meeting->slots = [];
            } elseif ($action === 'request') {
                abort_if($meeting->status === 'requested', 422);
                $meeting->status = 'requested';
                $title = 'New interview times requested';
            } else {
                abort_if(($action === 'decline' && $meeting->starts_at) || ($action === 'cancel' && ! $employer && ! $meeting->starts_at), 422);
                $meeting->status = $action === 'decline' ? 'declined' : 'cancelled';
                $meeting->active_until = now();
                $title = 'Interview '.$meeting->status;
            }
            $meeting->response_reminded_at = null;
            $meeting->revision++;
            $meeting->saveOrFail();
            $this->notify($meeting, $employer ? $candidate : $owner, $title);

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

    private function offer(Interview $meeting, User $owner, array $slots): void
    {
        foreach ($slots as $slot) {
            $time = CarbonImmutable::parse($slot, 'UTC');
            if ($meeting->starts_at?->equalTo($time)) {
                throw ValidationException::withMessages(['slots' => 'Choose a different time from the confirmed appointment.']);
            }
            $this->checkConflict($meeting, $owner, $time);
        }
        $meeting->slots = $slots;
        $meeting->status = 'proposed';
        // Keep a confirmed time reserved until its replacement is accepted.
        if (! $meeting->starts_at) {
            $meeting->active_until = end($slots);
        }
    }

    private function checkConflict(Interview $meeting, User $person, CarbonImmutable $time): void
    {
        if (Interview::visibleTo($person)->when($meeting->exists, fn ($q) => $q->whereKeyNot($meeting->id))
            ->where('starts_at', '<', $time->addMinutes($meeting->duration))
            ->where('active_until', '>', $time)->exists()) {
            throw ValidationException::withMessages(['slots' => 'This time conflicts with a confirmed interview. Choose another time.']);
        }
    }

    private function notify(Interview $meeting, User $recipient, string $title): void
    {
        NoticeCenter::send($recipient, NoticeTopic::Interviews, $title, 'Sign in to review your interview schedule.',
            'interviews.show', ['interview' => $meeting->id], 'interview-'.$meeting->id.'-'.$meeting->revision, ['revision' => $meeting->revision]);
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
