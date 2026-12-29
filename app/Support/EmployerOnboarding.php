<?php

namespace App\Support;

use App\Enums\ListingStatus;
use App\Models\Employer;
use App\Models\HiringMember;
use App\Models\JobListing;
use App\Models\PlatformSetting;
use App\Models\User;

final readonly class EmployerOnboarding
{
    private function __construct(
        public ?Employer $company,
        public ?JobListing $job,
        public int $step,
    ) {}

    public static function available(User $user): bool
    {
        if (! PlatformSetting::option('posting') || ! $user->can([
            'employer-portal', 'company.own.view', 'company.own.update',
            'jobs.own.view', 'jobs.own.create', 'jobs.own.update', 'jobs.own.submit',
        ])) {
            return false;
        }

        // Editing, closing or deleting an old listing must not restart setup.
        return ! $user->jobListings()->withTrashed()->whereNotNull('job_listings.first_published_at')->exists();
    }

    public static function dashboard(User $user): ?self
    {
        if (! self::available($user)) {
            return null;
        }

        // Resume a specific listing with its own company. Never combine progress
        // across businesses or use a teammate's listings.
        $job = $user->jobListings()->with('employer')
            ->whereIn('job_listings.status', [ListingStatus::Draft, ListingStatus::Rejected, ListingStatus::Pending])
            ->whereHas('employer', fn ($company) => $company->accepting())
            ->orderByRaw("case when job_listings.status = 'pending' then 0 else 1 end")
            ->latest('job_listings.updated_at')->latest('job_listings.id')->first();

        if ($job) {
            return new self($job->employer, $job, match ($job->status) {
                ListingStatus::Pending => 4,
                ListingStatus::Rejected => 2,
                default => 3,
            });
        }

        $company = $user->employers()
            ->orderByRaw("case status when 'active' then 0 when 'pending' then 1 when 'rejected' then 2 else 3 end")
            ->latest('updated_at')->latest('id')->first();

        if (! $company && HiringMember::availableTo($user)->whereNotNull('accepted_at')->exists()) {
            return null;
        }

        return new self($company, null, $company?->acceptsListings() ? 2 : 1);
    }
}
