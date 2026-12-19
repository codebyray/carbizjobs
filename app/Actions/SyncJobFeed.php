<?php

namespace App\Actions;

use App\Models\JobImportRun;
use App\Models\JobListing;
use App\Models\JobSource;
use App\Services\Feeds\FeedClient;
use App\Services\Feeds\FeedException;
use App\Services\Feeds\NormalizePartnerJob;
use App\Services\Feeds\UsaJobsFeed;
use App\Support\JobIdentity;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

final class SyncJobFeed
{
    public function __construct(private FeedClient $client, private UsaJobsFeed $usaJobs) {}

    public function run(string $slug, bool $enable = false, bool $preview = false): JobImportRun
    {
        $config = config('job-feeds')[$slug] ?? throw new FeedException('Unknown job feed.');
        $lock = Cache::lock('jobs:sync:'.$slug, 600);
        if (! $lock->get()) {
            throw new FeedException('This feed is already syncing.');
        }

        try {
            $source = JobSource::where('slug', $slug)->first() ?? new JobSource;
            $source->slug = $slug;
            if (! $source->is_enabled && ! $preview && ! $enable) {
                throw new FeedException('This feed is paused.');
            }
            $activate = $enable && ! $source->is_enabled;
            $source->forceFill([
                'name' => $config['name'], 'attribution' => $config['name'], 'website' => $config['website'] ?? null,
            ]);
            $run = new JobImportRun;
            $run->forceFill(['started_at' => now(), 'imported' => 0, 'skipped' => 0, 'removed' => 0]);
            if (! $preview) {
                $source->save();
                $source->importRuns()->save($run);
            }

            try {
                $rows = match ($config['driver']) {
                    'usajobs' => $this->usaJobs->rows(),
                    'json' => $this->client->partner($config),
                    default => throw new FeedException('Unknown feed format.'),
                };
                $mapper = new NormalizePartnerJob;
                $jobs = [];
                foreach ($rows as $index => $row) {
                    try {
                        $job = $row === null && $config['driver'] === 'usajobs' ? null : $mapper->normalize($row, $config['hosts']);
                    } catch (FeedException $e) {
                        throw new FeedException('Record '.($index + 1).'. '.$e->getMessage());
                    }

                    if (! $job) {
                        $run->skipped++;

                        continue;
                    }
                    $id = Str::lower($job['external_id']);
                    if (isset($jobs[$id])) {
                        throw new FeedException('Duplicate source ID. Check the feed before retrying.');
                    }
                    $jobs[$id] = $job;
                }

                $run->imported = count($jobs);
                if ($preview) {
                    return $run;
                }

                DB::transaction(function () use ($jobs, $run, $source, $activate) {
                    $current = JobSource::lockForUpdate()->findOrFail($source->id);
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

                    $run->removed = $source->externalJobs()->whereNull('withdrawn_at')
                        ->whereIntegerNotInRaw('id', $ids)->update(['withdrawn_at' => now()]);
                    $current->forceFill(['is_enabled' => true, 'last_synced_at' => now()])->save();
                    $run->forceFill(['status' => 'completed', 'finished_at' => now()])->save();
                });

                return $run;
            } catch (Throwable $exception) {
                $message = $exception instanceof FeedException ? $exception->getMessage() : 'Import failed. Check the feed format and database.';
                if (! $preview) {
                    $run->forceFill(['status' => 'failed', 'finished_at' => now(), 'imported' => 0, 'removed' => 0, 'error' => $message])->save();
                }

                throw new FeedException($message);
            }
        } finally {
            $lock->release();
        }
    }
}
