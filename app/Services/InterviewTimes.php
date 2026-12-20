<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use DateTimeZone;
use Illuminate\Validation\ValidationException;

final class InterviewTimes
{
    public static function zones(): array
    {
        $zones = [
            'America/New_York' => 'Eastern · New York',
            'America/Chicago' => 'Central · Chicago',
            'America/Denver' => 'Mountain · Denver',
            'America/Phoenix' => 'Arizona · Phoenix',
            'America/Los_Angeles' => 'Pacific · Los Angeles',
            'America/Anchorage' => 'Alaska · Anchorage',
            'Pacific/Honolulu' => 'Hawaii · Honolulu',
        ];
        $other = [];
        foreach (['US', 'PR', 'VI', 'GU', 'MP', 'AS'] as $country) {
            foreach (DateTimeZone::listIdentifiers(DateTimeZone::PER_COUNTRY, $country) as $zone) {
                $other[$zone] = str_replace(['America/', 'Pacific/', '_', '/'], ['', '', ' ', ' · '], $zone);
            }
        }
        asort($other);

        return $zones + $other;
    }

    // A wall time can be missing in spring or refer to two different instants in fall.
    public static function parse(array $slots, string $zone): array
    {
        $times = [];
        foreach ($slots as $index => $slot) {
            if (! $slot) {
                continue;
            }
            $time = CarbonImmutable::createFromFormat('!Y-m-d\TH:i', $slot, $zone);
            $matches = fn ($instant) => $instant->setTimezone($zone)->format('Y-m-d\TH:i') === $slot;
            $utc = $time->utc();
            if (! $matches($utc) || $matches($utc->subHour()) || $matches($utc->addHour())) {
                throw ValidationException::withMessages(['slots.'.$index => 'Choose a different time outside the daylight saving change.']);
            }
            if (! $utc->isFuture() || $utc->gt(now()->addYear())) {
                throw ValidationException::withMessages(['slots.'.$index => 'Choose a future time within the next year.']);
            }
            $times[] = $utc->toDateTimeString();
        }
        sort($times);

        return $times;
    }
}
