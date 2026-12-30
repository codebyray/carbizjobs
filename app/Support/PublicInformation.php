<?php

namespace App\Support;

final class PublicInformation
{
    public const POLICIES = [
        'privacy' => 'Confirm retention periods, data sharing and the privacy request process.',
        'terms' => 'Verify renewal terms, recruiting access and the account appeal process.',
        'posting-guidelines' => 'Check pay disclosures, applicant safety and moderation procedures.',
        'refund-policy' => 'Decide refund eligibility, request windows and response times.',
    ];

    public static function isDraft(string $slug): bool
    {
        $page = config('information.'.$slug, []);
        if (! isset(self::POLICIES[$slug]) && ! array_key_exists('effective_on', $page) && ! array_key_exists('draft', $page)) {
            return false;
        }

        $date = $page['effective_on'] ?? '';

        return ($page['draft'] ?? true) !== false || ! is_string($date)
            || ! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $parts)
            || ! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])
            || $date > now('UTC')->toDateString();
    }
}
