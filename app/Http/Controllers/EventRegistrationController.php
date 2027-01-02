<?php

namespace App\Http\Controllers;

use App\Models\EventInvitation;
use App\Models\EventRegistration;
use App\Models\HiringEvent;
use App\Services\CalendarEvent;
use App\Services\EventAttendance;
use App\Services\InterviewTimes;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class EventRegistrationController
{
    public function browse(Request $request): View
    {
        $filters = $request->validate([
            'q' => 'nullable|string|max:100', 'location' => 'nullable|string|max:100',
            'format' => 'nullable|in:virtual,in_person,shop_tour,workplace_visit,visits', 'days' => 'nullable|in:7,30,90',
            'page' => 'sometimes|integer|min:1',
        ]);
        $query = HiringEvent::visible()->with(['company' => fn ($q) => $q->withBusinessBadge()])->withCount(['confirmed', 'slots']);
        if ($term = $filters['q'] ?? null) {
            $match = '%'.addcslashes($term, '%_\\').'%';
            $query->where(fn ($q) => $q->where('title', 'like', $match)
                ->orWhereHas('company', fn ($c) => $c->where('name', 'like', $match))
                ->orWhereHas('jobs', fn ($jobs) => $jobs->publiclyAttributed()->forHiring()
                    ->whereColumn('job_listings.employer_id', 'hiring_events.employer_id')->where('title', 'like', $match)));
        }
        if ($location = $filters['location'] ?? null) {
            foreach (preg_split('/[\s,]+/', $location, -1, PREG_SPLIT_NO_EMPTY) as $part) {
                $query->where(fn ($q) => $q->where('city', 'like', '%'.addcslashes($part, '%_\\').'%')
                    ->orWhere('state_code', strtoupper($part))->orWhere('zip_code', $part));
            }
        }
        if ($format = $filters['format'] ?? null) {
            match ($format) {
                'visits' => $query->whereNotNull('visit_type'),
                'in_person', 'virtual' => $query->where('format', $format),
                default => $query->where('visit_type', $format),
            };
        }
        if ($days = $filters['days'] ?? null) {
            $query->where('starts_at', '<=', now()->addDays((int) $days));
        }
        $events = $query->orderBy('starts_at')->orderBy('id')->paginate(12)->withQueryString();

        return view('events.browse', compact('events', 'filters'));
    }

    public function index(Request $request): View
    {
        $entries = EventRegistration::where('user_id', $request->user()->id)
            ->whereHas('event', fn ($event) => $event->publicPage()->where('accept_rsvps', true))
            ->with(['event.company', 'slot'])->orderBy(HiringEvent::select('starts_at')->whereColumn('hiring_events.id', 'event_registrations.hiring_event_id'))
            ->paginate(15);

        $invitations = EventInvitation::pendingFor($request->user())->with(['event.company.ownerIdentity', 'event.company.currentVerification'])
            ->latest('id')->paginate(10, ['*'], 'invites');

        return view('events.index', compact('entries', 'invitations'));
    }

    public function show(Request $request, int $id): View
    {
        $event = HiringEvent::publicPage()->where('accept_rsvps', true)->withCount('confirmed')->findOrFail($id);
        $entry = $event->registrations()->where('user_id', $request->user()->id)->with('slot')->first();
        $blocked = EventAttendance::blocked($event, $request->user());
        $position = $entry?->status === 'waiting' ? $event->waiting()->eligibleFor($event)->where('id', '<=', $entry->id)->count() : null;
        $slots = $entry?->status === 'confirmed' && ! $entry->visit && ! $blocked && ! $event->registrationClosed()
            ? $event->slots()->doesntHave('booking')->get() : collect();

        return view('events.show', compact('event', 'entry', 'position', 'slots', 'blocked'));
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $input = $request->validate([
            'action' => 'required|in:join,cancel,book,release',
            'entry' => 'required|integer|min:0', 'version' => 'required|integer|min:0', 'revision' => 'required|integer|min:1',
            'consent' => 'required_if:action,join|accepted_if:action,join',
            'slot' => 'required_if:action,book|integer|min:1',
        ]);
        $notice = EventAttendance::change($request->user(), $id, $input);

        return to_route('candidate.events.show', $id)->with('notice', $notice);
    }

    public function slots(Request $request, int $id): RedirectResponse
    {
        $input = $request->validate([
            'revision' => 'required|integer|min:1',
            'remove' => 'sometimes|integer|min:1',
            'start' => 'required_without:remove|date_format:Y-m-d\TH:i',
            'duration' => 'required_without:remove|integer|in:15,30,45,60',
            'count' => 'required_without:remove|integer|between:1,24',
        ]);
        DB::transaction(function () use ($request, $id, $input) {
            $event = HiringEvent::ownedBy($request->user())->whereNull('visit_type')->where('accept_rsvps', true)->lockForUpdate()->findOrFail($id);
            abort_if($event->registrationClosed(), 403);
            if ($event->revision !== (int) $input['revision']) {
                throw ValidationException::withMessages(['revision' => 'Review the updated event before changing the schedule.']);
            }
            if (isset($input['remove'])) {
                $slot = $event->slots()->findOrFail($input['remove']);
                if ($slot->booking()->exists()) {
                    throw ValidationException::withMessages(['slot' => 'You cannot remove a reserved interview.']);
                }
                $slot->delete();

                return;
            }
            $start = InterviewTimes::unambiguous($input['start'], $event->timezone);
            $count = (int) $input['count'];
            $duration = (int) $input['duration'];
            $end = $start?->addMinutes($duration * $count);
            if (! $start || $start->lt($event->starts_at) || $end->gt($event->ends_at)
                || $start->setTimezone($event->timezone)->offset !== $end->setTimezone($event->timezone)->offset) {
                throw ValidationException::withMessages(['start' => 'Choose times within the event, outside daylight saving changes.']);
            }
            if ($event->slots()->count() + $count > 100 || $event->slots()->where('starts_at', '<', $end)->where('ends_at', '>', $start)->exists()) {
                throw ValidationException::withMessages(['start' => 'Choose non-overlapping times, up to 100 slots per event.']);
            }
            for ($i = 0; $i < $count; $i++) {
                $event->slots()->forceCreate(['starts_at' => $start, 'ends_at' => $start->addMinutes($duration)]);
                $start = $start->addMinutes($duration);
            }
        });

        return to_route('employer.events.show', $id)->with('notice', isset($input['remove']) ? 'Interview slot removed.' : 'Interview slots added.');
    }

    public function calendar(Request $request, int $id, string $kind): Response
    {
        $event = HiringEvent::visible()->findOrFail($id);
        $host = $request->user()->id === $event->owner_id && $request->user()->can(['employer-portal', ...HiringEvent::PERMISSIONS]);
        if ($request->has('booking')) {
            abort_unless($host && $kind === 'interview', 404);
            $entry = $event->confirmed()->eligibleFor($event)->findOrFail($request->integer('booking'));
        } else {
            $entry = $event->confirmed()->eligibleFor($event)->where('user_id', $request->user()->id)->first();
        }
        abort_unless($host || ($request->user()->can('candidate-portal') && $entry), 404);
        $slot = $kind === 'interview' ? $entry?->slot : null;
        abort_if($kind === 'interview' && ! $slot, 404);
        $uid = $slot ? 'event-interview-'.$entry->id : 'hiring-event-'.$event->id;
        $location = $event->format === 'virtual' ? 'Virtual' : $event->venue.', '.$event->address.', '.$event->location().' '.$event->zip_code;
        $data = CalendarEvent::render('Hiring events', $uid, $event->revision + ($slot ? $entry->version : 0),
            $slot ? $entry->updated_at->max($event->updated_at) : $event->updated_at,
            $slot?->starts_at ?? $event->starts_at, $slot?->ends_at ?? $event->ends_at,
            ($slot ? 'Interview · ' : '').$event->title.' · '.$event->company->name,
            $location, implode("\n", array_filter([$event->instructions, $event->visitor_requirements, $event->publicUrl()])));

        return response($data, 200, ['Content-Type' => 'text/calendar; charset=utf-8',
            'Cache-Control' => 'private, no-store', 'Content-Disposition' => 'attachment; filename="'.$uid.'.ics"']);
    }
}
