<?php

namespace App\Services;

use App\Models\ExternalJob;
use App\Models\JobAlert;
use App\Models\JobListing;
use App\Support\JobFacets;
use App\Support\JobLocation;
use App\Support\JobSearch;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

final class CandidateDigest
{
    private array $queries;

    public function __construct(private JobAlert $alert, array $criteria, CarbonInterface $until)
    {
        $since = $alert->last_checked_at ?? $alert->created_at;
        // A follow starts after the current second, excluding openings already on the profile.
        $direct = JobListing::discoverable()->with('employer')
            ->where('published_at', $alert->employer_id ? '>' : '>=', $since)->where('published_at', '<', $until);
        if ($alert->employer_id !== null) {
            $this->queries = [$direct->where('employer_id', $alert->employer_id)
                ->where('is_confidential', false)->latest('published_at')->latest('id')];

            return;
        }

        $facets = new JobFacets($criteria);
        $location = new JobLocation($criteria['location'] ?? '', $criteria['radius'] ?? JobLocation::DEFAULT_MILES);
        $feeds = array_keys(array_filter(config('job-feeds'), fn ($feed) => ($feed['alerts'] ?? false) && $feed['driver'] !== 'live'));
        // Imports can bring older openings to the board for the first time.
        $partners = ExternalJob::visible()->with('source')->whereHas('source', fn ($q) => $q->whereIn('slug', $feeds))
            ->where('external_jobs.created_at', '>=', $since)->where('external_jobs.created_at', '<', $until)
            ->where('apply_url', 'not like', 'https://carbizjobs.invalid/%');
        $this->queries = array_map(fn ($query) => JobSearch::filter($query, $location, $facets, $criteria['q'] ?? '', counts: false), [$direct, $partners]);
    }

    // Called under the candidate lock. Track a publication once per channel, even
    // if a daily saved search and weekly employer follow overlap in either order.
    public function matches(string $channel): array
    {
        $matches = [];
        $receipts = [];
        foreach ($this->queries as $base) {
            $query = clone $base;
            if ($query->getModel() instanceof JobListing) {
                $query->whereNotExists(fn ($q) => $q->selectRaw('1')->from('job_alert_deliveries')
                    ->where('user_id', $this->alert->user_id)->where('channel', $channel)
                    ->whereColumn('job_listing_id', 'job_listings.id')
                    ->whereColumn('job_alert_deliveries.published_at', 'job_listings.published_at'));
            }
            foreach ($query->limit(10 - count($matches))->get() as $job) {
                if ($job->isSample()) {
                    continue;
                }
                $matches[] = $job;
                if ($job instanceof JobListing) {
                    $receipts[] = ['user_id' => $this->alert->user_id, 'job_listing_id' => $job->id,
                        'published_at' => $job->published_at, 'channel' => $channel];
                }
            }
            if (count($matches) === 10) {
                break;
            }
        }
        if ($receipts) {
            DB::table('job_alert_deliveries')->insert($receipts);
        }

        return $matches;
    }

    public static function describe(JobListing|ExternalJob $job): array
    {
        $partner = $job instanceof ExternalJob;

        return [
            'title' => $job->title,
            'company' => $partner ? $job->company_name : $job->publicCompanyName(),
            'place' => $job->city ? $job->city.', '.$job->state_code : 'Remote · '.implode(', ', $job->eligible_states ?: ['US']),
            'source' => $partner ? ($job->source->attribution ?: $job->source->name) : null,
            'affiliate' => $partner && $job->source->isAffiliate(),
            'url' => $job->publicUrl('alerts'),
        ];
    }
}
