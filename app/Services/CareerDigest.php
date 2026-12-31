<?php

namespace App\Services;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

final class CareerDigest
{
    public static function month(): CarbonImmutable
    {
        return CarbonImmutable::now('UTC')->startOfMonth()->subMonth();
    }

    public static function summary(User $user, CarbonImmutable $month): ?string
    {
        $start = $month->toDateString();
        $end = $month->endOfMonth()->toDateString();
        $goals = $user->careerGoals()->get(['completed_on', 'milestones']);
        $open = $goals->whereNull('completed_on')->count();
        $finished = $goals->filter(fn ($goal) => $goal->completed_on?->isSameMonth($month))->count();
        $steps = $goals->flatMap(fn ($goal) => $goal->milestones)
            ->filter(fn ($step) => $step['completed_on'] >= $start && $step['completed_on'] <= $end)->count();
        $courses = $user->trainingRecords()->whereBetween('completed_on', [$start, $end])
            ->selectRaw('count(*) as total, sum(hours) as hours')->first();
        $renewals = $user->certifications()->whereBetween('expires_on', [today(), today()->addDays(30)])->count();

        if (! ($open || $finished || $steps || $courses->total || $renewals)) {
            return null;
        }

        $highlights = collect(['milestone' => $steps, 'goal' => $finished, 'course' => $courses->total])
            ->filter()->map(fn ($n, $label) => $n.' '.Str::plural($label, $n))->join(', ', ' and ');
        $message = $highlights ? 'You completed '.$highlights.'. ' : '';
        if ($courses->hours > 0) {
            $message .= 'You logged '.(float) $courses->hours.' training '.((float) $courses->hours === 1.0 ? 'hour' : 'hours').'. ';
        }
        if ($open) {
            $message .= 'You have '.$open.' active '.Str::plural('goal', $open).'. ';
        }
        if ($renewals) {
            $message .= $renewals.' '.($renewals === 1 ? 'certification is' : 'certifications are').' due for renewal within 30 days.';
        }

        return trim($message);
    }
}
