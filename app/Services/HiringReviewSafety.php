<?php

namespace App\Services;

final class HiringReviewSafety
{
    // Only complete groups are evaluated. Never retain a new timestamp, IP or user identifier.
    public static function assessBatch(array &$totals, int $rating, int $size): void
    {
        $batch = $totals['batch'] ?? ['low' => 0, 'high' => 0, 'size' => 0];
        $batch['size']++;
        $batch['low'] += (int) ($rating === 1);
        $batch['high'] += (int) ($rating === 5);
        if ($totals['scores']['overall']['count'] % $size !== 0) {
            $totals['batch'] = $batch;

            return;
        }

        unset($totals['batch']);
        if ($batch['size'] === $size && max($batch['low'], $batch['high']) >= ceil(0.9 * $size)) {
            $totals['signals']['extreme'] = true;
        }
    }

    public static function warnings(array $signals, ?array $published, array $pending): array
    {
        $warnings = [];
        if (isset($signals['extreme'])) {
            $warnings[] = 'At least 90% of one group chose the same extreme rating.';
        }
        $prior = $published['categories']['overall']['average'] ?? null;
        if ($prior !== null && abs($pending['categories']['overall']['average'] - $prior) >= 1.5) {
            $warnings[] = 'The overall score shifted by at least 1.5 points since the last publication.';
        }

        return $warnings;
    }

    public static function unsafeReply(string $text): bool
    {
        return RecruitmentSafety::prompts($text) !== [];
    }

    public static function pressure(string $text): bool
    {
        return preg_match('~
            \b(?:
                blacklist(?:ed|ing)? | blackball(?:ed|ing)? | never[ ]hire[ ](?:you|them|anyone[ ]who)
                | (?:know|identified|find[ ]out)[ ]who[ ](?:you|wrote|posted|submitted|left|rated)
                | (?:delete|remove|change|retract|take[ ]down|edit)[ ](?:your|the|this)[ ](?:review|rating|feedback)
                | (?:send|show)[ ](?:us|me)[ ](?:proof[ ]of[ ]|a[ ]screenshot[ ]of[ ])?(?:your|the)[ ](?:review|rating|feedback)
                | (?:leave|give|post)[ ](?:us[ ])?(?:a[ ])?(?:5|five)[ -]star(?:s|[ ]rating|[ ]review)?
                | (?:name[ ]and[ ]shame|expose[ ]you|report[ ]you[ ]to|ruin[ ]your[ ]career)
            )\b~ux', $text) === 1;
    }
}
