<?php

namespace App\Services;

use App\Models\Interview;

final class InterviewCalendar
{
    public static function render(Interview $interview): string
    {
        $stamp = 'Ymd\THis\Z';
        $lines = [
            'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Car Business Jobs//Interviews//EN',
            'BEGIN:VEVENT', 'UID:interview-'.$interview->id.'@'.parse_url(config('app.url'), PHP_URL_HOST),
            'DTSTAMP:'.$interview->updated_at->utc()->format($stamp),
            'SEQUENCE:'.$interview->revision,
            'DTSTART:'.$interview->starts_at->utc()->format($stamp),
            'DTEND:'.$interview->active_until->utc()->format($stamp),
            'SUMMARY:'.self::escape('Interview · '.$interview->listing->title.' · '.$interview->contact->company->name),
            'LOCATION:'.self::escape($interview->location),
            'DESCRIPTION:'.self::escape(Interview::FORMATS[$interview->format].' · '.route('interviews.show', $interview)),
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
