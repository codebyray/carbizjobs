<?php

namespace App\Services;

use App\Enums\NoticeTopic;
use App\Jobs\NotifyEventAttendees;
use App\Models\ContactRequest;
use App\Models\EventRegistration;
use App\Models\HiringEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class EventAttendance
{
    // Called with the event locked. Never displace a confirmed attendee on an edit.
    public static function checkEdit(HiringEvent $event): void
    {
        if ($event->slots()->exists() && $event->isDirty(['starts_at', 'ends_at', 'timezone', 'accept_rsvps'])) {
            throw ValidationException::withMessages(['slots' => 'Remove interview slots before changing the schedule or registration method.']);
        }
        if ($event->registrations()->where('status', '!=', 'cancelled')->exists()) {
            if ($event->isDirty(['starts_at', 'ends_at', 'timezone', 'accept_rsvps', 'format', 'venue', 'address', 'zip_code'])) {
                throw ValidationException::withMessages(['schedule' => 'The schedule, venue and registration method cannot change with active RSVPs.']);
            }
            if ($event->visit_type && ($event->isDirty('visit_type') || ($event->capacity === 1) !== ($event->getOriginal('capacity') === 1))) {
                throw ValidationException::withMessages(['capacity' => 'The visit type and one-on-one or group format are locked while there are reservations.']);
            }
            if ($event->capacity && $event->confirmed()->count() > $event->capacity) {
                throw ValidationException::withMessages(['capacity' => 'Capacity cannot be lower than the confirmed guest count.']);
            }
        }
    }

    public static function blocked(HiringEvent $event, User $candidate): bool
    {
        return $event->owner_id === $candidate->id || ContactRequest::receivedBy($candidate)
            ->where('sender_id', $event->owner_id)->where('status', 'blocked')->exists();
    }

    // Callers serialize all seat changes on the event row. A rejoin gets a new id at the back of the line.
    public static function promote(HiringEvent $event): void
    {
        if (! $event->published_at || ! $event->accept_rsvps || $event->registrationClosed()) {
            return;
        }
        $free = $event->capacity === null ? PHP_INT_MAX : $event->capacity - $event->confirmed()->count();
        if ($free < 1) {
            return;
        }
        $ids = $event->waiting()->eligibleFor($event)->orderBy('id')->limit($free)->pluck('id');
        foreach ($ids->chunk(100) as $batch) {
            $event->waiting()->whereKey($batch->all())->update(['status' => 'confirmed', 'version' => DB::raw('version + 1')]);
            NotifyEventAttendees::dispatch($event->id, 'promoted', $batch->values()->all())->afterCommit();
        }
    }

    public static function notify(EventRegistration $entry, string $action): void
    {
        $title = $entry->event->visit_type ? match ($action) {
            'promoted' => 'A spot opened up · Visit confirmed',
            'cancelled' => 'Visit cancelled by the host',
            'updated' => 'Visit details changed',
            default => $entry->status === 'waiting' ? 'Visit waitlist joined' : 'Visit confirmed',
        } : match ($action) {
            'promoted' => 'A spot opened up · RSVP confirmed',
            'cancelled' => 'Hiring event cancelled',
            'updated' => 'Hiring event details changed',
            'slot' => $entry->slot_id ? 'Event interview booked' : 'Event interview released',
            default => $entry->label().' · Hiring event',
        };
        NoticeCenter::send($entry->user, NoticeTopic::HiringEvents, $title,
            $entry->event->title.' · '.$entry->event->schedule(), 'candidate.events.show', ['id' => $entry->hiring_event_id],
            "rsvp-{$entry->id}-{$entry->version}-{$entry->event->revision}-$action",
            ['entry' => $entry->id, 'version' => $entry->version, 'revision' => $entry->event->revision, 'action' => $action]);
    }

    public static function change(User $candidate, int $id, array $input): string
    {
        $action = $input['action'];
        // Fetch provider availability before holding locks, then verify the immutable slot and participants again.
        $availability = null;
        $participants = [];
        if ($action === 'book') {
            $preview = HiringEvent::visible()->where('accept_rsvps', true)->findOrFail($id);
            abort_unless(! $preview->registrationClosed() && ! self::blocked($preview, $candidate)
                && $preview->confirmed()->where('user_id', $candidate->id)->exists(), 403);
            $choice = $preview->slots()->findOrFail($input['slot']);
            $participants = [$candidate->id, $preview->owner_id];
            $availability = ExternalAvailability::load($participants, [$choice->starts_at->toDateTimeString()]);
        }

        return DB::transaction(function () use ($candidate, $id, $input, $action, $availability, $participants) {
            if ($availability) {
                $people = User::whereKey($participants)->orderBy('id')->lockForUpdate()->get();
            }
            $event = HiringEvent::visible()->where('accept_rsvps', true)->lockForUpdate()->findOrFail($id);
            $entry = $event->registrations()->where('user_id', $candidate->id)->lockForUpdate()->first();
            if ($event->revision !== (int) $input['revision'] || (int) ($entry?->id) !== (int) $input['entry'] || (int) ($entry?->version) !== (int) $input['version']) {
                throw ValidationException::withMessages(['event' => 'Your RSVP or the event changed. Review the latest details and try again.']);
            }
            if ($entry?->visit()->exists()) {
                throw ValidationException::withMessages(['event' => 'Attendance already recorded. Contact the event host to correct check-in.']);
            }
            if (in_array($action, ['join', 'book'], true)) {
                abort_if(self::blocked($event, $candidate), 403);
                if ($event->registrationClosed()) {
                    throw ValidationException::withMessages(['event' => 'Registration has closed.']);
                }
            }
            if ($action === 'join') {
                abort_if($entry && $entry->status !== 'cancelled', 409);
                self::promote($event);
                $entry?->delete();
                $entry = $event->registrations()->make();
                $entry->user_id = $candidate->id;
                $entry->status = $event->full() ? 'waiting' : 'confirmed';
                $entry->version = 1;
                $visit = collect(session('event_shares', []))->last(fn ($share) => $share['event'] === $event->id && $share['at'] >= now()->subDays(7)->timestamp);
                $entry->source = $visit['channel'] ?? null;
                $entry->save();
                $entry->setRelation('event', $event)->setRelation('user', $candidate);
                self::notify($entry, 'joined');

                return $entry->status === 'waiting' ? 'You joined the waitlist.' : ($event->visit_type ? 'Your visit is confirmed.' : 'Your RSVP is confirmed.');
            }
            abort_unless($entry && $entry->status !== 'cancelled', 404);
            if (! $event->starts_at->isFuture()) {
                throw ValidationException::withMessages(['event' => 'This event has already started.']);
            }
            if ($action === 'cancel') {
                $entry->status = 'cancelled';
                $entry->slot_id = null;
            } elseif ($action === 'release') {
                abort_unless($entry->slot_id, 404);
                $entry->slot_id = null;
            } else {
                abort_unless($entry->status === 'confirmed', 403);
                $slot = $event->slots()->whereDoesntHave('booking')->lockForUpdate()->find($input['slot']);
                if (! $slot) {
                    throw ValidationException::withMessages(['slot' => 'That interview time is unavailable. Choose another time.']);
                }
                $duration = (int) $slot->starts_at->diffInMinutes($slot->ends_at);
                $availability->ensureFree($people->modelKeys(), [$slot->starts_at], $duration);
                foreach ($people as $person) {
                    if (InterviewScheduling::eventConflict($person, $slot, $entry)) {
                        throw ValidationException::withMessages(['slot' => 'This time conflicts with another appointment. Choose another time.']);
                    }
                }
                $entry->slot_id = $slot->id;
            }
            $entry->version++;
            $entry->save();
            if ($action === 'cancel') {
                self::promote($event);

                return $event->visit_type ? 'Your visit reservation was cancelled.' : 'Your RSVP was cancelled.';
            }
            $entry->setRelation('event', $event)->setRelation('user', $candidate);
            self::notify($entry, 'slot');

            return $action === 'book' ? 'Interview time reserved.' : 'Interview released. Your RSVP is still confirmed.';
        }, 3);
    }
}
