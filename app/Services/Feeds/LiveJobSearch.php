<?php

namespace App\Services\Feeds;

use App\Models\ExternalJob;
use App\Models\JobListing;
use App\Models\JobSource;
use App\Support\JobIdentity;
use App\Support\JobLocation;
use Illuminate\Support\Facades\Crypt;

final class LiveJobSearch
{
    public function __construct(private FeedClient $client) {}

    public function search(JobSource $source, string $keywords, string $location, string $radius): array
    {
        $config = config('job-feeds')[$source->slug];
        $policy = $source->policy();
        $limit = $policy->values['batch_limit'];
        if ($radius === JobLocation::ANY) {
            if ((new JobLocation($location, $radius))->unlimited()) {
                $location = '';
            }
            $radius = null;
        }
        $config['url'] .= (str_contains($config['url'], '?') ? '&' : '?').http_build_query([
            'country' => 'US', 'q' => $keywords, 'location' => $location, 'radius' => $radius, 'limit' => $limit,
        ]);
        $mapper = new NormalizePartnerJob;
        $matches = [];
        foreach (array_slice($this->client->partner($config), 0, $limit) as $row) {
            $values = $mapper->normalize($row, $config['hosts'], $policy);
            if (! $values) {
                continue;
            }
            $job = (new ExternalJob)->forceFill($values);
            $key = JobIdentity::key($job, $job->company_name);
            $matches[$key] = [
                'title' => $job->title,
                'employer' => $job->company_name,
                'location' => $job->city ? $job->city.', '.$job->state_code : 'Remote · '.implode(', ', $job->eligible_states ?: ['US']),
                // Opaque short-lived form value, never persisted as an external job.
                'ticket' => Crypt::encryptString(json_encode([
                    'slug' => $source->slug, 'url' => $job->apply_url, 'key' => $key,
                    'until' => min(now()->addMinutes(15)->timestamp, $job->expires_at->timestamp),
                ], JSON_THROW_ON_ERROR)),
            ];
        }
        $keys = array_keys($matches);
        foreach ([JobListing::visible(), ExternalJob::visible()] as $query) {
            foreach ($query->whereIn('deduplication_key', $keys)->pluck('deduplication_key') as $key) {
                unset($matches[$key]);
            }
        }

        return array_values($matches);
    }
}
