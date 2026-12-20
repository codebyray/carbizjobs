<?php

namespace App\Services;

use App\Enums\EmployerStatus;
use App\Enums\ListingStatus;
use App\Models\User;
use App\Support\EmployerQuality;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

final class EmployerDigest
{
    private EmployerAnalytics $analytics;

    public function __construct(private User $owner, private CarbonImmutable $week)
    {
        $this->analytics = new EmployerAnalytics($owner, 7, null, null, $week);
    }

    public static function latestWeek(): CarbonImmutable
    {
        return CarbonImmutable::today('UTC')->startOfWeek(CarbonImmutable::MONDAY)->subWeek();
    }

    private function liveJobs(): HasManyThrough
    {
        return $this->owner->jobListings()->withoutSamples()
            ->where('employers.status', EmployerStatus::Active)
            ->where('job_listings.status', ListingStatus::Published)
            ->where('job_listings.published_at', '<', $this->analytics->end)
            ->where('job_listings.expires_at', '>', now());
    }

    public function summary(): ?array
    {
        $totals = $this->analytics->totals();
        $followers = $this->analytics->newFollowers();

        if (! $followers && ! array_sum((array) $totals) && ! $this->liveJobs()->exists()) {
            return null;
        }

        $lastDay = $this->week->addDays(6);
        $dates = $this->week->format($this->week->year === $lastDay->year ? 'M j' : 'M j, Y').' – '.$lastDay->format('M j, Y');

        return compact('dates', 'totals', 'followers');
    }

    // Rebuild for the current owner at delivery. No listing text or candidate details go into the inbox record.
    public function report(): ?array
    {
        if (! $this->week->equalTo(self::latestWeek())) {
            return null;
        }
        $summary = $this->summary();
        if (! $summary) {
            return null;
        }

        $expires = $this->liveJobs()->where('job_listings.expires_at', '<=', now()->addWeek())
            ->orderBy('job_listings.expires_at')->orderBy('job_listings.id')->limit(3)
            ->get(['job_listings.id', 'job_listings.title', 'job_listings.expires_at', 'employers.name as company']);

        return $summary + [
            'previous' => $this->analytics->totals(true),
            'top' => $this->analytics->topJobs(),
            'expiring' => $expires,
            'tips' => $this->recommendations(),
            'week' => $this->week->toDateString(),
        ];
    }

    private function recommendations(): array
    {
        $performance = [];
        $quality = [];
        $this->liveJobs()->with('employer')->select('job_listings.*')
            ->chunkById(100, function ($jobs) use (&$performance, &$quality) {
                $insights = ListingInsights::forJobs($jobs, $this->analytics->end);
                foreach ($jobs as $job) {
                    $summary = ['id' => $job->id, 'title' => $job->title, 'company' => $job->employer->name];
                    if (isset($insights[$job->id])) {
                        $insight = $insights[$job->id];
                        $performance[] = $summary + ['advice' => $insight->evidence.' '.$insight->advice];
                        if (count($performance) === 2) {
                            return false;
                        }
                    } elseif (count($quality) < 2) {
                        $missing = EmployerQuality::listing($job)->missing;
                        if ($missing) {
                            $quality[] = $summary + ['advice' => reset($missing)['tip']];
                        }
                    }
                }
            }, 'job_listings.id', 'id');

        return array_slice([...$performance, ...$quality], 0, 2);
    }
}
