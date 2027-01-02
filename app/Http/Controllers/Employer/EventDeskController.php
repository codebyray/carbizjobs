<?php

namespace App\Http\Controllers\Employer;

use App\Models\ContactRequest;
use App\Models\EventVisit;
use App\Models\HiringEvent;
use App\Models\PipelineEntry;
use App\Services\EventRecruiting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class EventDeskController
{
    private function host(Request $request, int $id, bool $lock = false): HiringEvent
    {
        $event = HiringEvent::ownedBy($request->user())->whereNotNull('published_at')->whereNull('cancelled_at')
            ->when($lock, fn ($q) => $q->lockForUpdate())->findOrFail($id);
        if ($lock && (! $event->deskOpen() || $event->revision !== $request->integer('revision'))) {
            throw ValidationException::withMessages(['event' => 'Check-in is not open or the event changed. Review the latest event details.']);
        }

        return $event;
    }

    public function index(Request $request, int $id): Response
    {
        $event = $this->host($request, $id);
        $input = $request->validate(['tab' => 'sometimes|in:expected,waiting,here,queue,absent,follow', 'q' => 'nullable|string|max:100', 'page' => 'sometimes|integer|min:1']);
        $tab = $input['tab'] ?? ($event->accept_rsvps && $event->ends_at->isFuture() ? 'expected' : 'here');
        $search = $input['q'] ?? '';
        $guests = $event->registrations()->eligibleFor($event)->doesntHave('visit');
        $visits = EventVisit::availableAt($event);
        $tabs = [
            'expected' => ['Expected', (clone $guests)->where('status', 'confirmed')->count()],
            'waiting' => ['Waitlist', (clone $guests)->where('status', 'waiting')->count()],
            'here' => ['Checked in', (clone $visits)->whereNotNull('checked_in_at')->count()],
            'queue' => ['Interview queue', $event->visit_type ? 0 : (clone $visits)->interviewQueue()->count()],
            'absent' => ['No-shows', (clone $visits)->whereNull('checked_in_at')->count()],
            'follow' => ['Follow-ups', $event->visit_type ? 0 : (clone $visits)->outstanding()->count()],
        ];
        if ($event->visit_type) {
            unset($tabs['queue'], $tabs['follow']);
            abort_unless(isset($tabs[$tab]), 404);
        }
        $registered = in_array($tab, ['expected', 'waiting'], true);
        $query = match ($tab) {
            'expected','waiting' => $guests->where('status', $tab === 'waiting' ? 'waiting' : 'confirmed')->with(['user:id,name', 'slot']),
            'absent' => $visits->whereNull('checked_in_at'),
            'queue' => $visits->interviewQueue()->orderByRaw("case when interview = 'interviewing' then 0 else 1 end")->orderBy('checked_in_at'),
            'follow' => $visits->outstanding()->orderBy('follow_up_on'),
            'here' => $visits->whereNotNull('checked_in_at')->latest('checked_in_at'),
        };
        if (! $registered) {
            $query->with(['registration.user:id,name', 'registration.slot']);
        }
        if ($search !== '') {
            $match = '%'.addcslashes($search, '%_\\').'%';
            // Walk-in names are encrypted. Only search the host's own event.
            $ids = $registered ? [] : $event->visits()->whereNotNull('walk_in_key')->select('id', 'guest_name')->lazyById()
                ->filter(fn ($row) => str_contains(mb_strtolower($row->guest_name), mb_strtolower($search)))->pluck('id')->all();
            $query->where(fn ($q) => $q->whereHas($registered ? 'user' : 'registration.user', fn ($u) => $u->where('name', 'like', $match))->orWhereIn('id', $ids));
        }
        $rows = $query->orderBy('id')->paginate(20)->withQueryString();
        $used = $event->seatsUsed();

        return response()->view('employer.events.desk', compact('event', 'used', 'tab', 'tabs', 'rows', 'registered', 'search'))
            ->header('Cache-Control', 'private, no-store');
    }

    private function requireSeat(HiringEvent $event): void
    {
        if ($event->capacity !== null && $event->seatsUsed() >= $event->capacity) {
            throw ValidationException::withMessages(['capacity' => 'All seats are reserved. Check for no-shows before admitting another guest.']);
        }
    }

    public function attendance(Request $request, int $id): RedirectResponse
    {
        $data = $request->validate(['entry' => 'required|integer|min:1', 'version' => 'required|integer|min:1', 'action' => 'required|in:check,absent,admit']);
        $visit = DB::transaction(function () use ($request, $id, $data) {
            $event = $this->host($request, $id, true);
            $entry = $event->registrations()->eligibleFor($event)->where('status', $data['action'] === 'admit' ? 'waiting' : 'confirmed')
                ->lockForUpdate()->findOrFail($data['entry']);
            if ($entry->version !== (int) $data['version'] || $entry->visit()->exists()) {
                throw ValidationException::withMessages(['entry' => 'Attendance or registration changed. Refresh the guest list.']);
            }
            if ($data['action'] !== 'check' && $event->starts_at->isFuture()) {
                throw ValidationException::withMessages(['event' => 'Wait until the event starts to release or reassign seats.']);
            }
            $admit = $data['action'] === 'admit';
            if ($admit) {
                abort_unless($event->ends_at->isFuture(), 403);
                $this->requireSeat($event);
                $entry->status = 'confirmed';
            }
            $entry->version++;
            $entry->save();

            return $event->visits()->forceCreate(['event_registration_id' => $entry->id, 'from_waitlist' => $admit,
                'checked_in_at' => $data['action'] === 'absent' ? null : now()]);
        }, 3);

        return back(fallback: route('employer.events.desk', $id))
            ->with('desk_visit', $visit->id)
            ->with('notice', $data['action'] === 'absent' ? 'No-show recorded.' : 'Guest checked in.');
    }

    public function walkIn(Request $request, int $id): RedirectResponse
    {
        $input = $request->validate(['name' => 'required|string|max:100', 'email' => 'nullable|email:rfc|max:254',
            'consent' => 'accepted', 'key' => 'required|uuid']);
        if (filled($input['email'] ?? null) && ! $request->boolean('permission')) {
            throw ValidationException::withMessages(['permission' => 'Confirm permission for email follow-up or leave the email blank.']);
        }
        $visit = DB::transaction(function () use ($request, $id, $input) {
            $event = $this->host($request, $id, true);
            abort_if($event->visit_type, 403);
            if ($event->starts_at->isFuture() || $event->ends_at->lte(now())) {
                throw ValidationException::withMessages(['event' => 'Add walk-ins while the event is in progress.']);
            }
            if (EventVisit::where('walk_in_key', $input['key'])->exists()) {
                throw ValidationException::withMessages(['key' => 'This walk-in was already recorded.']);
            }
            $this->requireSeat($event);

            return $event->visits()->forceCreate(['walk_in_key' => $input['key'], 'guest_name' => $input['name'],
                'guest_email' => $input['email'] ?? null, 'consented_at' => now(), 'checked_in_at' => now()]);
        }, 3);

        return to_route('employer.events.visit', [$id, $visit])->with('notice', 'Walk-in checked in.');
    }

    public function show(Request $request, int $id, int $visit): Response
    {
        $event = $this->host($request, $id);
        $guest = EventVisit::availableAt($event)->with(['registration.user:id,name', 'registration.slot'])->findOrFail($visit);
        $viewer = $request->user();
        $candidate = $guest->registration?->user_id;
        $conversation = ! $event->visit_type && $candidate && $viewer->can('use-messages') && $guest->checked_in_at
            ? ContactRequest::conversationsFor($viewer)->where('sender_id', $viewer->id)->where('employer_id', $event->employer_id)
                ->whereHas('profile', fn ($p) => $p->where('user_id', $candidate))->value('id') : null;
        $canRecruit = ! $event->visit_type && $candidate && $guest->checked_in_at && $viewer->can(['applications.own.view', 'applications.own.update']);
        $card = $canRecruit && $guest->pipeline_entry_id ? PipelineEntry::accessibleTo($viewer)->with('listing')->find($guest->pipeline_entry_id) : null;
        $jobs = $canRecruit && ! $guest->pipeline_entry_id ? EventRecruiting::options($event, $viewer, $candidate) : collect();

        return response()->view('employer.events.visit', compact('event', 'guest', 'conversation', 'canRecruit', 'card', 'jobs'))
            ->header('Cache-Control', 'private, no-store');
    }

    private function lockedVisit(HiringEvent $event, int $id, Request $request): EventVisit
    {
        $guest = EventVisit::availableAt($event)->lockForUpdate()->findOrFail($id);
        if ($guest->revision !== $request->integer('version')) {
            throw ValidationException::withMessages(['version' => 'This attendee changed. Review the latest details before saving.']);
        }

        return $guest;
    }

    public function update(Request $request, int $id, int $visit): RedirectResponse
    {
        $input = $request->validate(['action' => 'required|in:undo,interview,schedule,complete,clear',
            'interview' => 'nullable|in:queued,interviewing,completed,declined,missed', 'notes' => 'nullable|string|max:2000',
            'date' => 'required_if:action,schedule|nullable|date_format:Y-m-d|after_or_equal:'.now(PipelineEntry::TIMEZONE)->toDateString()]);
        $action = $input['action'];
        DB::transaction(function () use ($request, $id, $visit, $input, $action) {
            $event = $this->host($request, $id, true);
            $guest = $this->lockedVisit($event, $visit, $request);
            abort_if($event->visit_type && $action !== 'undo', 403);
            if ($action === 'undo') {
                if (! $guest->canUndo()) {
                    throw ValidationException::withMessages(['guest' => 'This attendee already has interview, follow-up or recruiting activity.']);
                }
                if (! $guest->checked_in_at) {
                    $this->requireSeat($event);
                }
                if ($entry = $guest->registration) {
                    if ($guest->from_waitlist) {
                        $entry->status = 'waiting';
                    }
                    $entry->version++;
                    $entry->save();
                }
                $guest->delete();

                return;
            }
            abort_unless($guest->checked_in_at, 404);
            if ($action === 'interview') {
                $result = $input['interview'] ?? null;
                if (in_array($result, ['queued', 'interviewing'], true) && $event->ends_at->lte(now()) && $result !== $guest->interview) {
                    throw ValidationException::withMessages(['interview' => 'This event ended. Record the final interview outcome.']);
                }
                if ($result === 'missed' && (! $guest->registration?->slot || $guest->registration->slot->starts_at->isFuture())) {
                    throw ValidationException::withMessages(['interview' => 'Only a past booked interview can be marked missed.']);
                }
                $guest->interview = $result;
                $guest->interviewed_at = $result === 'completed' ? ($guest->interviewed_at ?? now()) : null;
                $guest->notes = $input['notes'] ?? null;
            } elseif ($action === 'schedule') {
                if ($guest->completed_at || $guest->follow_up_on?->toDateString() !== $input['date']) {
                    $guest->follow_up_on = $input['date'];
                    $guest->reminded_at = $guest->completed_at = null;
                }
            } else {
                abort_unless($guest->follow_up_on && ! $guest->completed_at, 409);
                if ($action === 'complete') {
                    $guest->completed_at = now();
                } else {
                    $guest->follow_up_on = $guest->reminded_at = null;
                }
            }
            $guest->revision++;
            $guest->save();
        }, 3);

        return $action === 'undo' ? to_route('employer.events.desk', $id)->with('notice', 'Attendance corrected.')
            : to_route('employer.events.visit', [$id, $visit])->with('notice', $action === 'interview' ? 'Interview details saved.' : 'Follow-up updated.');
    }

    public function pipeline(Request $request, int $id, int $visit): RedirectResponse
    {
        $input = $request->validate(['job' => 'required|integer|min:1', 'stage' => 'required|in:shortlisted,interested,interviewing']);
        DB::transaction(function () use ($request, $id, $visit, $input) {
            $event = $this->host($request, $id, true);
            $guest = $this->lockedVisit($event, $visit, $request);
            abort_if($event->visit_type, 403);
            abort_unless($guest->checked_in_at && $guest->event_registration_id && ! $guest->pipeline_entry_id, 404);
            $card = EventRecruiting::link($event, $request->user(), $guest->registration->user_id, $input);
            $guest->pipeline_entry_id = $card->id;
            $guest->revision++;
            $guest->save();
        }, 3);

        return to_route('employer.events.visit', [$id, $visit])->with('notice', 'Recruiting pipeline linked.');
    }
}
