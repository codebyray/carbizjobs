<?php

namespace App\Support;

use App\Enums\ListingStatus;
use App\Enums\Workplace;
use App\Models\Employer;
use App\Models\ExternalJob;
use App\Models\JobListing;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

final class JobIdentity
{
    public static function existingKeys(Employer $company, array $keys, ?int $except = null): Collection
    {
        return $company->jobListings()
            ->when($except, fn ($q) => $q->whereKeyNot($except))
            ->whereIn('deduplication_key', array_values($keys))
            ->whereIn('status', [ListingStatus::Draft, ListingStatus::Pending, ListingStatus::Rejected, ListingStatus::Published])
            ->where(fn ($q) => $q->where('status', '!=', ListingStatus::Published)->orWhere('expires_at', '>', now()))
            ->pluck('deduplication_key')->flip();
    }

    private static function normalize(string $text): string
    {
        return Str::of($text)->ascii()->lower()
            ->replace('&', ' and ')->replaceMatches('/[^a-z0-9]+/', ' ')->squish()->toString();
    }

    public static function cityKey(JobListing|ExternalJob $job): string
    {
        return self::normalize($job->city ?? '').' '.$job->state_code;
    }

    public static function key(JobListing|ExternalJob $job, string $company): string
    {
        $states = $job->eligible_states ?? [];
        sort($states);
        $location = $job->workplace === Workplace::Remote
            ? 'remote '.implode(' ', $states)
            : self::cityKey($job);

        return hash('sha256', implode('|', [
            preg_replace('/ (inc|llc|corp|incorporated)$/', '', self::normalize($company)),
            self::normalize($job->title),
            $location,
        ]));
    }
}
