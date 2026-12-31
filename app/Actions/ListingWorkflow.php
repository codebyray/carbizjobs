<?php

namespace App\Actions;

use App\Enums\EmployerStatus;
use App\Enums\ListingStatus;
use App\Models\JobListing;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Services\BoardNotices;
use App\Services\ReferralProgram;
use Illuminate\Support\Facades\Gate;

final class ListingWorkflow
{
    private static function needsReview(JobListing $job, string $action): bool
    {
        return PlatformSetting::option($action === 'renew' ? 'review_renewals' : 'review_jobs')
            || $job->employer->status !== EmployerStatus::Active;
    }

    // Both single and bulk callers hold a row lock inside a transaction.
    public static function submit(JobListing $job, string $action, ?User $automaticOwner = null): bool
    {
        Gate::forUser($automaticOwner ?? auth()->user())->authorize($action, $job);
        if (! $automaticOwner) {
            $job->confirmed_open_at = now();
        }
        $job->ensureReadyForReview();
        // Close the previous term and any placements before publishing a renewal.
        $job->forceFill([
            'status' => ListingStatus::Pending, 'submitted_at' => now(),
            'published_at' => null, 'expires_at' => null, 'reviewed_at' => null, 'reviewed_by' => null, 'review_notes' => null,
        ])->saveOrFail();
        if (self::needsReview($job, $action)) {
            BoardNotices::submitted($job);

            return false;
        }

        $job->status = ListingStatus::Published;
        $job->saveOrFail();
        ReferralProgram::published($job->employer, $job);
        BoardNotices::reviewed($job->employer, $job, 'publish');

        return true;
    }

    public static function unpublish(JobListing $job): bool
    {
        Gate::authorize('unpublish', $job);
        $withdraw = $job->status === ListingStatus::Pending;
        $job->forceFill([
            'status' => $withdraw ? ListingStatus::Draft : ListingStatus::Archived,
            'submitted_at' => $withdraw ? null : $job->submitted_at,
        ])->saveOrFail();

        return $withdraw;
    }
}
