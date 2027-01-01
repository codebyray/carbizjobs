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
use Illuminate\Support\Str;

final class CandidateDigest
{
    private array $queries;

    public function __construct(private JobAlert $alert, array $criteria, ?CarbonInterface $until = null)
    {
        $since = $alert->last_checked_at ?? $alert->created_at;
        // A follow starts after the current second, excluding openings already on the profile.
        $direct = JobListing::visible()->forHiring()->with('employer');
        if ($until) {
            $direct->where('published_at', '<', $until);
            if (! isset($criteria['campus'])) {
                $direct->where('published_at', $alert->employer_id ? '>' : '>=', $since);
            }
        }
        if ($alert->employer_id !== null) {
            $this->queries = [$direct->where('employer_id', $alert->employer_id)
                ->where('is_confidential', false)->latest('published_at')->latest('id')];

            return;
        }

        $facets = new JobFacets($criteria);
        $location = new JobLocation($criteria['location'] ?? '', $criteria['radius'] ?? JobLocation::DEFAULT_MILES);
        if (isset($criteria['campus'])) {
            if ($until && $facets->campus) {
                // Schools can feature an existing opening after the alert was created.
                $direct->where(fn ($jobs) => $jobs->where('published_at', '>=', $since)
                    ->orWhereIn('job_listings.id', DB::table('school_job_listings')->select('job_listing_id')
                        ->where('trade_school_id', $facets->campus->school->id)
                        ->where('featured_at', '>=', $since)->where('featured_at', '<', $until)));
            }
            $this->queries = [JobSearch::filter($direct, $location, $facets, $criteria['q'] ?? '', counts: false)];

            return;
        }
        $feeds = array_keys(array_filter(config('job-feeds'), fn ($feed) => ($feed['alerts'] ?? false) && $feed['driver'] !== 'live'));
        // Imports can bring older openings to the board for the first time.
        $partners = ExternalJob::visible()->withoutSamples()->with('source')->whereHas('source', fn ($q) => $q->whereIn('slug', $feeds));
        if ($until) {
            $partners->where('external_jobs.created_at', '>=', $since)->where('external_jobs.created_at', '<', $until);
        }
        $this->queries = array_map(fn ($query) => JobSearch::filter($query, $location, $facets, $criteria['q'] ?? '', counts: false), [$direct, $partners]);
    }

    public function count(): int
    {
        return array_sum(array_map(fn ($query) => $query->count(), $this->queries));
    }

    // Scheduled matches run under a candidate lock. Previews ignore previous deliveries.
    public function matches(?string $channel = null): array
    {
        $matches = [];
        foreach ($this->queries as $base) {
            $query = clone $base;
            if ($channel !== null) {
                $direct = $query->getModel() instanceof JobListing;
                $query->whereNotExists(function ($q) use ($direct, $channel) {
                    $q->selectRaw('1')->from($direct ? 'job_alert_deliveries' : 'external_job_alert_deliveries')
                        ->where('user_id', $this->alert->user_id)->where('channel', $channel);
                    if ($direct) {
                        $q->whereColumn('job_listing_id', 'job_listings.id')
                            ->whereColumn('job_alert_deliveries.published_at', 'job_listings.published_at');
                    } else {
                        $q->whereColumn('external_job_id', 'external_jobs.id');
                    }
                });
            }
            foreach ($query->limit(10 - count($matches))->get() as $job) {
                if (! $job->previewOnly()) {
                    $matches[] = $job;
                }
            }
            if (count($matches) === 10) {
                break;
            }
        }

        return $matches;
    }

    public function record(string $channel, array $matches): string
    {
        $id = (string) Str::uuid();
        DB::table('job_alert_sends')->insert(['id' => $id, 'channel' => $channel, 'created_at' => now()]);
        $receipt = ['user_id' => $this->alert->user_id, 'channel' => $channel, 'send_id' => $id];
        $rows = [];
        foreach ($matches as $job) {
            if ($job instanceof JobListing) {
                $rows['job_alert_deliveries'][] = $receipt + ['job_listing_id' => $job->id, 'published_at' => $job->published_at];
            } else {
                $rows['external_job_alert_deliveries'][] = $receipt + ['external_job_id' => $job->id];
            }
        }
        foreach ($rows as $table => $batch) {
            DB::table($table)->insert($batch);
        }

        return $id;
    }

    public static function describe(JobListing|ExternalJob $job, ?string $send = null, bool $test = false): array
    {
        $partner = $job instanceof ExternalJob;

        return [
            'title' => $job->title,
            'company' => $partner ? $job->company_name : $job->publicCompanyName(),
            'place' => $job->city ? $job->city.', '.$job->state_code : 'Remote · '.implode(', ', $job->eligible_states ?: ['US']),
            'source' => $partner ? ($job->source->attribution ?: $job->source->name) : null,
            'affiliate' => $partner && $job->source->isAffiliate(),
            'url' => $test ? $job->publicUrl() : $job->publicUrl().'?via=alerts'.($send ? '&digest='.$send : ''),
        ];
    }
}
