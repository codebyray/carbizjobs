<?php

namespace App\Services;

use App\Models\CalendarConnection;
use App\Models\Interview;
use App\Models\InterviewAvailability;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

// A single scheduling attempt. Fetch outside the interview transaction and discard
// the busy intervals at the end of the request. Never persist a participant's agenda.
final class ExternalAvailability
{
    private array $busy = [];

    private array $checked = [];

    public static function load(array $participants, ?array $slots): self
    {
        $result = new self;
        if ($slots === []) {
            return $result;
        }
        $connections = CalendarConnection::whereIn('user_id', $participants)->get();
        if ($connections->isEmpty()) {
            return $result;
        }

        // Bound chained requests when several providers or widely separated dates are involved.
        $deadline = hrtime(true) + 12_000_000_000;
        $windows = self::windows($slots);
        foreach ($connections as $connection) {
            $result->checked[] = $connection->id;
            $result->busy[$connection->user_id][] = InterviewCalendarProvider::busy($connection, $windows, $deadline);
        }

        return $result;
    }

    private static function windows(?array $slots): array
    {
        // Cover the maximum gap and duration even if preferences change during the check.
        $gap = max(InterviewAvailability::BUFFERS);
        $span = max(Interview::DURATIONS) + $gap;
        if ($slots === null) {
            $now = CarbonImmutable::now('UTC');

            return [[$now->subMinutes($gap), $now->addDays(InterviewScheduling::DAYS + 1)]];
        }

        // Starts are sorted. Bound each request when manual proposals are months apart.
        $windows = [];
        foreach ($slots as $slot) {
            $start = CarbonImmutable::parse($slot, 'UTC');
            $last = array_key_last($windows);
            if ($last === null || $start->gt($windows[$last][0]->addDays(InterviewScheduling::DAYS + 1))) {
                $windows[] = [$start->subMinutes($gap), $start->addMinutes($span)];
            } else {
                $windows[$last][1] = $start->addMinutes($span);
            }
        }

        return $windows;
    }

    public function filter(array $participants, array $slots, int $duration): array
    {
        if (! $slots) {
            return [];
        }
        // The write paths hold participant locks here. A newly linked or replaced
        // calendar cannot be treated as free based on the earlier snapshot.
        if (CalendarConnection::whereIn('user_id', $participants)->whereNotIn('id', $this->checked)->exists()) {
            throw ValidationException::withMessages(['calendar' => 'Calendar connections changed. Please try again.']);
        }

        foreach ($participants as $id) {
            if (! isset($this->busy[$id])) {
                continue;
            }
            $settings = InterviewAvailability::find($id);
            $gap = $settings?->enabled ? $settings->buffer : 0;
            foreach ($this->busy[$id] as $intervals) {
                foreach ($intervals as [$start, $end]) {
                    $before = $start->subMinutes($duration + $gap);
                    $after = $end->addMinutes($gap);
                    $slots = array_filter($slots, fn ($time) => $time->lte($before) || $time->gte($after));
                }
            }
        }

        return $slots;
    }

    public function ensureFree(array $participants, array $slots, int $duration): void
    {
        if (count($this->filter($participants, $slots, $duration)) !== count($slots)) {
            throw ValidationException::withMessages(['calendar' => 'A proposed time is no longer available. Choose another time or request new options.']);
        }
    }
}
