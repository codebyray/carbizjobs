<?php

namespace App\Services;

use App\Models\EmployerReputation;

final class HiringRecommendations
{
    private const TIPS = [
        'updates' => 'Set a date for the next update when you acknowledge an application. Send a short status message even if a decision is still pending.',
        'timing' => 'Assign a decision owner before the interview and reserve time for a debrief within two business days.',
        'schedule' => 'Offer several interview times with a time zone, estimated duration and a way to reschedule.',
        'pay' => 'Include the pay range, commission structure and benefits in the listing. Confirm them before the first interview.',
        'duties' => 'Review the listing with the hiring manager. Describe a typical shift, the tools required and how success is measured.',
        'respect' => 'Use the same job-related questions for every applicant. Leave time for questions and follow up personally after interviews.',
    ];

    private const CATEGORIES = [
        'communication' => 'updates', 'professionalism' => 'respect',
        'accuracy' => 'duties', 'interview' => 'schedule',
    ];

    public static function forProfile(EmployerReputation $profile): array
    {
        $tips = [];
        foreach (self::TIPS as $topic => $tip) {
            if (in_array($topic, $profile->published_themes ?? [], true)) {
                $tips[$topic] = ['title' => HiringFeedback::IMPROVEMENTS[$topic], 'reason' => 'Recurring theme', 'tip' => $tip];
            }
        }

        $categories = collect($profile->published['categories'])->only(array_keys(self::CATEGORIES))->sortBy('average');
        foreach ($categories as $key => $score) {
            if ($score['average'] < 4) {
                $topic = self::CATEGORIES[$key];
                $tips[$topic] ??= [
                    'title' => HiringFeedback::IMPROVEMENTS[$topic],
                    'reason' => HiringFeedback::RATINGS[$key][0].' · '.number_format($score['average'], 1).'/5',
                    'tip' => self::TIPS[$topic],
                ];
            }
        }

        return array_values($tips);
    }
}
