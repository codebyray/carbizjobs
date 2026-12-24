<?php

namespace App\Support;

use DateTimeZone;

final class UsTimeZones
{
    public static function options(): array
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
}
