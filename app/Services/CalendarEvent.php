<?php

namespace App\Services;

use Carbon\CarbonInterface;

final class CalendarEvent
{
    public static function render(
        string $product,
        string $uid,
        int $revision,
        CarbonInterface $updated,
        CarbonInterface $start,
        CarbonInterface $end,
        string $summary,
        string $location,
        string $description,
    ): string {
        $stamp = 'Ymd\THis\Z';
        $lines = [
            'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Car Business Jobs//'.$product.'//EN',
            'BEGIN:VEVENT', 'UID:'.$uid.'@'.parse_url(config('app.url'), PHP_URL_HOST),
            'DTSTAMP:'.$updated->toImmutable()->utc()->format($stamp),
            'SEQUENCE:'.$revision,
            'DTSTART:'.$start->toImmutable()->utc()->format($stamp),
            'DTEND:'.$end->toImmutable()->utc()->format($stamp),
            'SUMMARY:'.self::escape($summary),
            'LOCATION:'.self::escape($location),
            'DESCRIPTION:'.self::escape($description),
            'STATUS:CONFIRMED', 'CLASS:PRIVATE', 'END:VEVENT', 'END:VCALENDAR',
        ];

        return implode("\r\n", array_map(self::fold(...), $lines))."\r\n";
    }

    private static function escape(string $text): string
    {
        return strtr($text, ['\\' => '\\\\', "\r\n" => '\n', "\r" => '\n', "\n" => '\n', ',' => '\,', ';' => '\;']);
    }

    private static function fold(string $line): string
    {
        $result = '';
        while (strlen($line) > 75) {
            $part = mb_strcut($line, 0, 75, 'UTF-8');
            $result .= $part."\r\n";
            $line = ' '.substr($line, strlen($part));
        }

        return $result.$line;
    }
}
