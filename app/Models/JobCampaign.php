<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

final class JobCampaign extends Model
{
    public const CHANNELS = [
        'link' => 'Shared link', 'referral' => 'Employee referrals', 'email' => 'Email',
        'linkedin' => 'LinkedIn', 'facebook' => 'Facebook', 'social' => 'Other social media',
        'graphic' => 'Graphic QR', 'flyer' => 'Flyer QR or URL', 'qr' => 'Standalone QR',
    ];

    public const METRICS = [
        'view' => 'Views', 'save' => 'Saves', 'click' => 'Outbound clicks',
        'apply_start' => 'Apply starts', 'apply_submit' => 'Applications',
    ];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'published_at' => 'datetime'];
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(JobListing::class, 'job_listing_id');
    }

    #[Scope]
    protected function ownedBy(Builder $query, User $owner): void
    {
        $query->where('owner_id', $owner->id)->whereHas('job', fn ($job) => $job
            ->whereColumn('job_listings.employer_id', 'job_campaigns.employer_id')
            ->whereHas('employer', fn ($company) => $company->where('user_id', $owner->id)));
    }

    // A printed code must never follow a transfer, confidential edit or later publication.
    #[Scope]
    protected function available(Builder $query): void
    {
        $query->whereHas('job', fn ($job) => $job->publiclyAttributed()->forHiring()
            ->whereColumn('job_listings.employer_id', 'job_campaigns.employer_id')
            ->whereColumn('job_listings.published_at', 'job_campaigns.published_at')
            ->whereHas('employer', fn ($company) => $company->whereColumn('employers.user_id', 'job_campaigns.owner_id')));
    }

    public function url(string $channel): string
    {
        return route('jobs.share', [$this->code, $channel]);
    }

    public function metrics(): array
    {
        $counts = [];
        $rows = DB::table('listing_events')->where('job_campaign_id', $this->id)
            ->whereIn('event', array_keys(self::METRICS))->groupBy('share_channel', 'event')
            ->selectRaw('share_channel, event, count(*) as total')->get();
        foreach ($rows as $row) {
            $counts[$row->share_channel][$row->event] = $row->total;
        }

        return $counts;
    }
}
