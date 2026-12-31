<?php

namespace App\Jobs;

use App\Enums\NoticeTopic;
use App\Models\JobListing;
use App\Services\ApplicationLinkCheck;
use App\Services\NoticeCenter;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

final class CheckListingLink implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 600;

    public function __construct(public int $listingId) {}

    public function uniqueId(): string
    {
        return (string) $this->listingId;
    }

    public function handle(ApplicationLinkCheck $checker): void
    {
        $listing = JobListing::discoverable()->whereNotNull('apply_url')->find($this->listingId);
        if (! $listing || $listing->acceptsOnSite()) {
            return;
        }

        [$health, $status] = $checker->inspect($listing->apply_url);
        DB::transaction(function () use ($listing, $health, $status) {
            $job = JobListing::discoverable()->lockForUpdate()->find($listing->id);
            if (! $job || $job->apply_url !== $listing->apply_url || ! $job->published_at->equalTo($listing->published_at)) {
                return;
            }
            $checked = now();
            // Monitoring must not reorder listings or count as an employer edit.
            JobListing::whereKey($job->id)->toBase()->update([
                'link_health' => $health, 'link_http_status' => $status, 'link_checked_at' => $checked,
            ]);

            if ($health === 'broken' && $job->link_health !== 'broken') {
                NoticeCenter::send($job->employer->user, NoticeTopic::Expiration, 'Application link needs attention',
                    $job->title." returned HTTP $status. Check the destination before candidates apply.",
                    'employer.listings.show', [$job->id], 'broken-'.$job->id.'-'.$checked->timestamp, ['maintenance' => 'broken', 'term' => $job->expires_at->timestamp]);
            }
        });
    }
}
