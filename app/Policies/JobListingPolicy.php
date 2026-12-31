<?php

namespace App\Policies;

use App\Enums\ListingStatus;
use App\Models\JobListing;
use App\Models\PlatformSetting;
use App\Models\User;

class JobListingPolicy
{
    public function view(User $user, JobListing $listing): bool
    {
        return $user->can('jobs.own.view') && $listing->employer?->user_id === $user->id;
    }

    public function promote(User $user, JobListing $listing): bool
    {
        return $this->view($user, $listing) && $user->can('jobs.own.update')
            && JobListing::visible()->whereKey($listing->id)->exists();
    }

    public function update(User $user, JobListing $listing): bool
    {
        return ! $listing->employer_feed_id && $this->view($user, $listing) && $user->can('jobs.own.update')
            && $listing->employer->acceptsListings()
            && ! in_array($listing->effectiveStatus(), [ListingStatus::Published, ListingStatus::Pending], true);
    }

    public function submit(User $user, JobListing $listing): bool
    {
        return ! $listing->employer_feed_id && PlatformSetting::option('posting') && $this->view($user, $listing) && $user->can('jobs.own.submit')
            && $listing->status === ListingStatus::Draft && $listing->employer->acceptsListings();
    }

    public function renew(User $user, JobListing $listing): bool
    {
        return PlatformSetting::option('posting') && $this->update($user, $listing) && $user->can('jobs.own.submit') && $listing->effectiveStatus() === ListingStatus::Expired;
    }

    public function duplicate(User $user, JobListing $listing): bool
    {
        return PlatformSetting::option('posting') && $this->view($user, $listing) && $user->can(['jobs.own.create', 'jobs.own.update']) && $listing->employer->acceptsListings();
    }

    public function unpublish(User $user, JobListing $listing): bool
    {
        return $this->view($user, $listing) && $user->can('jobs.own.unpublish')
            && in_array($listing->effectiveStatus(), [ListingStatus::Published, ListingStatus::Pending], true);
    }

    public function delete(User $user, JobListing $listing): bool
    {
        return $this->view($user, $listing) && $user->can('jobs.own.delete')
            && ! in_array($listing->effectiveStatus(), [ListingStatus::Published, ListingStatus::Pending], true);
    }
}
