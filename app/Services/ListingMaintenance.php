<?php

namespace App\Services;

use App\Actions\ListingWorkflow;
use App\Enums\EmployerStatus;
use App\Enums\ListingStatus;
use App\Enums\NoticeTopic;
use App\Models\Employer;
use App\Models\JobListing;
use App\Models\User;
use App\Support\JobIdentity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ListingMaintenance
{
    public const REMIND_DAYS = 21;

    public const CONFIRM_DAYS = 60;

    public static function needingConfirmation(Builder $live): Builder
    {
        return $live->whereNull('employer_feed_id')
            ->whereRaw('coalesce(confirmed_open_at, published_at) <= ?', [now()->subDays(self::REMIND_DAYS)]);
    }

    public static function stale(JobListing $job): bool
    {
        return ! $job->employer_feed_id && ! $job->previewOnly() && $job->effectiveStatus() === ListingStatus::Published
            && $job->employer->status === EmployerStatus::Active
            && ($job->confirmed_open_at ?? $job->published_at)?->lte(now()->subDays(self::REMIND_DAYS));
    }

    public static function remind(JobListing $listing): bool
    {
        return DB::transaction(function () use ($listing) {
            $job = JobListing::visible()->forHiring()->whereNull('stale_reminded_at')->lockForUpdate()->find($listing->id);
            if (! $job || ! self::stale($job)) {
                return false;
            }

            $since = $job->confirmed_open_at ?? $job->published_at;
            $sent = NoticeCenter::send($job->employer->user, NoticeTopic::Expiration, 'Still hiring?',
                $job->title.' was last confirmed on '.$since->format('M j, Y').'. Confirm it is still open or close it to stop applications.',
                'employer.listings.show', [$job->id], 'stale-'.$job->id.'-'.$since->timestamp, ['maintenance' => 'stale', 'since' => $since->timestamp]);
            JobListing::whereKey($job->id)->toBase()->update(['stale_reminded_at' => now()]);

            return $sent;
        });
    }

    public static function current(User $user, int $id, array $context): bool
    {
        $job = $user->jobListings()->whereKey($id)->first();
        if (! $job) {
            return false;
        }

        if (isset($context['term']) && $job->expires_at?->timestamp !== $context['term']) {
            return false;
        }

        return match ($context['maintenance'] ?? null) {
            'broken' => $job->link_health === 'broken' && $job->effectiveStatus() === ListingStatus::Published
                && $job->employer->status === EmployerStatus::Active,
            'stale' => self::stale($job) && ($job->confirmed_open_at ?? $job->published_at)->timestamp === $context['since'],
            'blocked' => $job->effectiveStatus() === ListingStatus::Expired && ! $job->auto_renew,
            default => true,
        };
    }

    public static function renew(JobListing $listing): bool
    {
        return DB::transaction(function () use ($listing) {
            $company = Employer::lockForUpdate()->find($listing->employer_id);
            $job = $company?->jobListings()->where('auto_renew', true)->lockForUpdate()->find($listing->id);
            if (! $job || $job->effectiveStatus() !== ListingStatus::Expired) {
                return false;
            }
            $job->setRelation('employer', $company);
            $owner = $company->user;
            $reason = match (true) {
                $job->previewOnly(), $company->status !== EmployerStatus::Active, ! $owner?->hasVerifiedEmail(),
                ! $owner->can('employer-portal'), ! $owner->can('renew', $job) => 'Posting is unavailable for this listing.',
                $job->expires_at->lt(now()->subDay()) => 'The previous term ended over a day ago.',
                ! $job->confirmed_open_at?->gt(now()->subDays(self::CONFIRM_DAYS)) => 'Please confirm you are still hiring.',
                ! $job->acceptsOnSite() && ($job->link_health !== 'healthy' || ! $job->link_checked_at?->gte(now()->subDays(2))) => 'The application link could not be verified recently.',
                JobIdentity::existingKeys($company, [JobIdentity::key($job, $company->name)], $job->id)->isNotEmpty() => 'Another listing already exists for this position and location.',
                default => null,
            };

            if (! $reason) {
                try {
                    $job->ensureReadyForReview();
                } catch (ValidationException) {
                    $reason = 'Review your job details before renewing.';
                }
            }
            if ($reason) {
                // Invalid or outdated posting data must never prevent opting out.
                JobListing::whereKey($job->id)->toBase()->update(['auto_renew' => false]);
                NoticeCenter::send($owner, NoticeTopic::Expiration, 'Automatic renewal stopped', $job->title.'. '.$reason,
                    'employer.listings.show', [$job->id], 'term-'.$job->id.'-'.$job->expires_at->timestamp.'-0',
                    ['maintenance' => 'blocked', 'term' => $job->expires_at->timestamp]);

                return false;
            }

            ListingWorkflow::submit($job, 'renew', $owner);

            return true;
        }, 3);
    }
}
