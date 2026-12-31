<?php

namespace App\Console\Commands;

use App\Enums\ListingStatus;
use App\Jobs\CheckListingLink;
use App\Models\JobListing;
use App\Services\ListingMaintenance;
use Illuminate\Console\Command;

final class MaintainListings extends Command
{
    protected $signature = 'listings:maintain {--dry-run : Count due listings without dispatching checks or making changes}';

    protected $description = 'Renew opted-in openings, remind owners and queue public application link checks';

    public function handle(): int
    {
        $dry = $this->option('dry-run');
        $expired = JobListing::where('auto_renew', true)->where('status', ListingStatus::Published)
            ->where('expires_at', '<=', now());
        $stale = ListingMaintenance::needingConfirmation(JobListing::visible()->forHiring())->whereNull('stale_reminded_at');
        $links = JobListing::discoverable()->whereNotNull('apply_url')
            ->where(fn ($q) => $q->whereNull('link_checked_at')->orWhere('link_checked_at', '<=', now()->subDay()))
            ->orderBy('link_checked_at')->orderBy('id')->limit(100)->pluck('id');

        $this->info(($dry ? 'Preview' : 'Due').' · '.$expired->count().' renewal attempts · '.$stale->count().' stale listings · '.$links->count().' link checks');
        if (! $dry) {
            $expired->eachById(function ($job) {
                ListingMaintenance::renew($job);
            });
            $stale->eachById(function ($job) {
                ListingMaintenance::remind($job);
            });
            foreach ($links as $id) {
                CheckListingLink::dispatch($id);
            }
        }

        return self::SUCCESS;
    }
}
