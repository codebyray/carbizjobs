<?php

namespace App\Actions;

use App\Enums\NoticeTopic;
use App\Models\JobImportRun;
use App\Models\JobListing;
use App\Models\JobSource;
use App\Services\Feeds\FeedBatch;
use App\Services\Feeds\FeedClient;
use App\Services\Feeds\FeedException;
use App\Services\Feeds\JobsApiJob;
use App\Services\Feeds\NormalizePartnerJob;
use App\Services\Feeds\TheJobsApi;
use App\Services\Feeds\UsaJobsFeed;
use App\Services\NoticeCenter;
use App\Support\JobIdentity;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

final class SyncJobFeed
{
    public function __construct(private FeedClient $client, private UsaJobsFeed $usaJobs, private TheJobsApi $jobsApi) {}

    public function run(string $slug, bool $enable = false, bool $preview = false): JobImportRun
    {
        $config = config('job-feeds')[$slug] ?? throw new FeedException('Unknown job feed.');
        $lock = Cache::lock('jobs:sync:'.$slug, 600);
        if (! $lock->get()) {
            throw new FeedException('This feed is already syncing.');
        }

        try {
            $source = JobSource::provider($slug);
            if (! $source->ready()) {
                throw new FeedException('Set THEJOBSAPI_KEY on the server first.');
            }
            if ($source->driver() === 'live') {
                throw new FeedException('Live providers only run on candidate request.');
            }
            if (! $source->is_enabled && ! $preview && ! $enable) {
                throw new FeedException('This feed is paused.');
            }
            $activate = $enable && ! $source->is_enabled;

            $run = new JobImportRun;
            $run->forceFill(['started_at' => now(), 'imported' => 0, 'skipped' => 0, 'removed' => 0]);
            if (! $preview) {
                $source->save();
                $source->importRuns()->save($run);
            }

            try {
                [$batch, $jobs, $withdraw] = $this->prepare($source, $config, $preview, $run);
                $run->imported = count($jobs);
                if ($preview) {
                    $run->sample = array_map(fn ($job) => collect($job)->only(['title', 'company_name', 'city', 'state_code'])->all(), array_slice($jobs, 0, 5));

                    return $run;
                }

                $this->publish($jobs, $run, $source, $activate, $batch, $withdraw);

                return $run;
            } catch (Throwable $exception) {
                $message = $exception instanceof FeedException ? $exception->getMessage() : 'Import failed. Check the feed format and database.';
                if (! $preview) {
                    $run->forceFill(['status' => 'failed', 'finished_at' => now(), 'imported' => 0, 'removed' => 0, 'error' => $message])->save();
                    NoticeCenter::admins(NoticeTopic::Feeds, 'Partner feed failed', $source->name.' could not refresh. Review the latest import run.', 'admin.feeds.show', [$slug]);
                }

                throw new FeedException($message);
            }
        } finally {
            $lock->release();
        }
    }

    private function prepare(JobSource $source, array $config, bool $preview, JobImportRun $run): array
    {
        $policy = $source->policy();
        $api = $source->driver() === 'thejobsapi';
        $batch = match ($source->driver()) {
            'usajobs' => new FeedBatch($this->usaJobs->rows()),
            'json','xml' => new FeedBatch($this->client->partner($config)),
            'thejobsapi' => $this->jobsApi->fetch($source, $preview),
            default => throw new FeedException('Unknown feed format.'),
        };
        if (count($batch->rows) > $policy->values['batch_limit']) {
            throw new FeedException('The complete feed exceeds your per-sync limit. Raise the limit or reduce the feed.');
        }
        $mapper = new NormalizePartnerJob;
        $adapter = $api ? new JobsApiJob : null;
        $jobs = [];
        $withdraw = $batch->withdraw;
        foreach ($batch->rows as $index => $raw) {
            try {
                $row = $api ? $adapter->map($raw, $policy) : $raw;
                $job = $row === null && ($api || $source->driver() === 'usajobs') ? null :
                    $mapper->normalize($row, $api ? [strtolower($raw['source_domain'])] : $config['hosts'], $policy);
            } catch (FeedException $e) {
                throw new FeedException('Record '.($index + 1).'. '.$e->getMessage());
            }
            if (! $job) {
                $run->skipped++;
                if ($api) {
                    $withdraw[] = (string) $raw['id'];
                }

                continue;
            }
            $id = Str::lower($job['external_id']);
            if (isset($jobs[$id])) {
                throw new FeedException('Duplicate source ID. Check the feed before retrying.');
            }
            $jobs[$id] = $job;
        }

        return [$batch, $jobs, $withdraw];
    }

    private function publish(array $jobs, JobImportRun $run, JobSource $source, bool $activate, FeedBatch $batch, array $withdraw): void
    {
        DB::transaction(function () use ($jobs, $run, $source, $activate, $batch, $withdraw) {
            $current = JobSource::lockForUpdate()->findOrFail($source->id);
            if ($current->settings != $source->settings) {
                throw new FeedException('Provider settings changed. Retry with the new rules.');
            }
            if (! $current->is_enabled && ! $activate) {
                throw new FeedException('Feed paused during sync.');
            }

            // Backfill listings created before the first partner import.
            JobListing::whereNull('deduplication_key')->with('employer')->eachById(function ($direct) {
                if ($direct->employer) {
                    JobListing::whereKey($direct->id)->whereNull('deduplication_key')
                        ->toBase()->update(['deduplication_key' => JobIdentity::key($direct, $direct->employer->name)]);
                }
            });

            $ids = [];
            $existing = $source->externalJobs()->whereIn('external_id', array_column($jobs, 'external_id'))
                ->get()->keyBy('external_id');
            foreach ($jobs as $values) {
                $job = $existing->get($values['external_id']) ?? $source->externalJobs()->make();
                $job->forceFill($values);
                $job->deduplication_key = JobIdentity::key($job, $job->company_name);
                $job->last_seen_at = now();
                $job->withdrawn_at = null;
                $job->save();
                $ids[] = $job->id;
            }

            $remove = $source->externalJobs()->whereNull('withdrawn_at')->whereIntegerNotInRaw('id', $ids);
            if ($batch->checkpoint !== null) {
                $remove->whereIn('external_id', $withdraw);
            }
            $run->removed = $remove->update(['withdrawn_at' => now()]);
            $current->forceFill(['is_enabled' => true, 'last_synced_at' => now(), 'sync_state' => $batch->checkpoint])->save();
            $run->forceFill(['status' => 'completed', 'finished_at' => now()])->save();
        });
    }
}
