<?php

namespace App\Services;

use App\Models\EventRegistration;
use App\Models\EventSlot;
use App\Models\Interview;
use App\Models\InterviewAvailability;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

final class InterviewScheduling
{
    public const DAYS = 14;

    // Freeze only the times the owner offered. A later edit can narrow an invitation,
    // but never grant access to a newly added day or a rolling calendar.
    public static function invite(Interview $meeting, User $owner, ExternalAvailability $calendars, array $hosts): void
    {
        $settings = InterviewAvailability::find($owner->id);
        if (! $settings?->enabled) {
            throw ValidationException::withMessages(['mode' => 'Enable weekly availability before offering self-scheduling.']);
        }
        $zone = $settings->timezone;
        $today = CarbonImmutable::now($zone)->startOfDay();
        $slots = [];
        for ($i = 0; $i < self::DAYS; $i++) {
            $day = $today->addDays($i);
            foreach ($settings->hours[$day->dayOfWeekIso] ?? [] as $window) {
                // Advance in wall-clock minutes, then resolve each start independently.
                $date = $day->toDateString().'T';
                $cursor = CarbonImmutable::parse($date.$window['start'], 'UTC');
                $end = CarbonImmutable::parse($date.$window['end'], 'UTC');
                while ($cursor->addMinutes($meeting->duration)->lte($end)) {
                    $start = InterviewTimes::unambiguous($cursor->format('Y-m-d\TH:i'), $zone);
                    if ($start && ! $meeting->starts_at?->equalTo($start)) {
                        $slots[] = $start;
                    }
                    $cursor = $cursor->addMinutes(15);
                }
            }
        }

        $slots = self::openings($meeting, $owner, $settings, $slots);
        $slots = $calendars->filter($hosts, $slots, $meeting->duration);
        if (! $slots) {
            throw ValidationException::withMessages(['mode' => 'No openings fit this interview in the next 14 days. Adjust availability or propose specific times.']);
        }
        $meeting->slots = array_values(array_map(fn ($start) => $start->toDateTimeString(), $slots));
        $meeting->status = 'proposed';
        $meeting->booking_until = end($slots)->subHours($settings->notice);
        if (! $meeting->starts_at) {
            $meeting->active_until = $meeting->booking_until;
        }
    }

    // Keep the original indexes so a disappearing option cannot shift a selection.
    // Candidate preferences are applied only for the candidate, never for the host.
    public static function choices(Interview $meeting, User $owner, ?User $candidate, ?User $interviewer): array
    {
        $settings = InterviewAvailability::find($owner->id);
        if (! $settings?->enabled || ! $meeting->booking_until?->isFuture()) {
            return [];
        }
        $slots = self::openings($meeting, $owner, $settings, $meeting->availableSlots());
        foreach (array_filter([$candidate, $interviewer]) as $person) {
            $slots = self::openings($meeting, $person, InterviewAvailability::find($person->id), $slots);
        }

        return $slots;
    }

    private static function openings(Interview $meeting, User $person, ?InterviewAvailability $settings, array $slots): array
    {
        if (! $slots) {
            return [];
        }
        if ($settings?->enabled) {
            $after = CarbonImmutable::now()->addHours($settings->notice);
            $slots = array_filter($slots, fn ($start) => $start->gt($after) && $settings->allows($start, $meeting->duration));
        }

        return self::withoutConflicts($meeting->duration, $person, $slots, $settings?->enabled ? $settings->buffer : 0, $meeting->id);
    }

    public static function conflicts(Interview $meeting, User $person, CarbonImmutable $start): bool
    {
        $settings = InterviewAvailability::find($person->id);

        return ! self::withoutConflicts($meeting->duration, $person, [$start], $settings?->enabled ? $settings->buffer : 0, $meeting->id);
    }

    public static function eventConflict(User $person, EventSlot $slot, EventRegistration $entry): bool
    {
        $duration = (int) $slot->starts_at->diffInMinutes($slot->ends_at);
        $settings = InterviewAvailability::find($person->id);

        return ! self::withoutConflicts($duration, $person, [$slot->starts_at], $settings?->enabled ? $settings->buffer : 0, replacing: $entry->id);
    }

    // Bounded queries per calendar, independent of the number of proposed starts.
    private static function withoutConflicts(int $duration, User $person, array $slots, int $buffer, ?int $interviewId = null, ?int $replacing = null): array
    {
        if (! $slots) {
            return [];
        }

        $from = reset($slots)->subMinutes($buffer);
        $until = end($slots)->addMinutes($duration + $buffer);
        $busy = Interview::when($interviewId, fn ($q) => $q->whereKeyNot($interviewId))
            ->whereNotIn('status', ['cancelled', 'declined'])
            ->where('starts_at', '<', $until)
            ->where('active_until', '>', $from)
            ->where(fn ($q) => $q->where(fn ($access) => $access->visibleTo($person))
                ->orWhere(fn ($assignment) => $assignment->approvedInterviewer($person)))
            ->get(['starts_at', 'active_until']);
        $booked = EventSlot::where('starts_at', '<', $until)
            ->where('ends_at', '>', $from)
            ->whereHas('booking', fn ($q) => $q->when($replacing, fn ($q) => $q->whereKeyNot($replacing))
                ->whereHas('event', fn ($event) => $event->visible()->where(fn ($q) => $q
                    ->where('owner_id', $person->id)->orWhere('event_registrations.user_id', $person->id))))
            ->get(['starts_at', 'ends_at']);
        foreach ($busy->concat($booked) as $appointment) {
            $before = $appointment->starts_at->subMinutes($duration + $buffer);
            $after = ($appointment->active_until ?? $appointment->ends_at)->addMinutes($buffer);
            $slots = array_filter($slots, fn ($start) => $start->lte($before) || $start->gte($after));
        }

        return $slots;
    }
}
