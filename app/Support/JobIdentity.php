<?php

namespace App\Support;

use App\Enums\Workplace;
use App\Models\ExternalJob;
use App\Models\JobListing;
use Illuminate\Support\Str;

final class JobIdentity
{
    public static function key(JobListing|ExternalJob $job, string $company): string
    {
        $normalize = static fn (string $text) => Str::of($text)->ascii()->lower()
            ->replace('&', ' and ')->replaceMatches('/[^a-z0-9]+/', ' ')->squish()->toString();
        $states = $job->eligible_states ?? [];
        sort($states);
        $location = $job->workplace === Workplace::Remote
            ? 'remote '.implode(' ', $states)
            : $normalize($job->city ?? '').' '.$job->state_code;

        return hash('sha256', implode('|', [
            preg_replace('/ (inc|llc|corp|incorporated)$/', '', $normalize($company)),
            $normalize($job->title),
            $location,
        ]));
    }
}
