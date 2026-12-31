<?php

namespace App\Services;

use App\Support\UsTimeZones;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

final class InterviewTimes
{
    public static function zones(): array
    {
        return UsTimeZones::options();
    }

    // A wall time can be missing in spring or refer to two different instants in fall.
    public static function unambiguous(string $slot, string $zone): ?CarbonImmutable
    {
        $utc = CarbonImmutable::createFromFormat('!Y-m-d\TH:i', $slot, $zone)->utc();
        $matches = fn ($instant) => $instant->setTimezone($zone)->format('Y-m-d\TH:i') === $slot;

        return $matches($utc) && ! $matches($utc->subHour()) && ! $matches($utc->addHour()) ? $utc : null;
    }

    public static function parse(array $slots, string $zone): array
    {
        $times = [];
        foreach ($slots as $index => $slot) {
            if (! $slot) {
                continue;
            }
            $utc = self::unambiguous($slot, $zone);
            if (! $utc) {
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
