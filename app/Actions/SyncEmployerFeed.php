<?php

namespace App\Actions;

use App\Enums\ListingStatus;
use App\Enums\NoticeTopic;
use App\Models\Employer;
use App\Models\EmployerFeed;
use App\Models\EmployerFeedRun;
use App\Models\PlatformSetting;
use App\Services\Feeds\EmployerSnapshot;
use App\Services\Feeds\FeedException;
use App\Services\NoticeCenter;
use App\Services\ReferralProgram;
use App\Support\JobIdentity;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

final class SyncEmployerFeed
{
    public function __construct(private EmployerSnapshot $snapshot) {}

    public function run(int $id, int $revision, string $trigger): ?EmployerFeedRun
    {
        return Cache::lock('employer-feed:'.$id, 300)->get(function () use ($id, $revision, $trigger) {
            $feed = EmployerFeed::with('employer.user')->find($id);
            if (! $this->current($feed, $revision)) {
                return null;
            }
            $started = now();
            try {
                // Never hold database locks over a network request.
                $open = $this->snapshot->read($feed);

                return $this->finish($feed, $trigger, $started, $open);
            } catch (Throwable $e) {
                if (! $e instanceof FeedException) {
                    report($e);
                }

                return $this->finish($feed, $trigger, $started, [], $e instanceof FeedException
                    ? $e->getMessage() : 'Import failed. Check the feed and contact support if this continues.');
            }
        }) ?: null;
    }

    private function current(?EmployerFeed $feed, int $revision): bool
    {
        return $feed && $feed->revision === $revision && $feed->status === 'active' && $feed->eligible();
    }

    private function finish(EmployerFeed $original, string $trigger, \DateTimeInterface $started, array $open, ?string $error = null): ?EmployerFeedRun
    {
        return DB::transaction(function () use ($original, $trigger, $started, $open, $error) {
            $company = Employer::lockForUpdate()->find($original->employer_id);
            $feed = EmployerFeed::lockForUpdate()->find($original->id);
            if (! $company || ! $this->current($feed, $original->revision) || $company->name !== $original->employer->name) {
                return null;
            }

            $stats = [];
            if ($error === null) {
                $stats = $this->reconcile($feed, $open);
                $feed->last_success_at = now();
                $feed->failing_since = null;
            } elseif (! $feed->failing_since) {
                $feed->failing_since = now();
                NoticeCenter::send($company->user, NoticeTopic::Listings, 'Job feed sync failed',
                    $company->name.' could not refresh. Check the import history. No jobs were changed.', 'employer.feeds.show', [$feed->id]);
                NoticeCenter::admins(NoticeTopic::Feeds, 'Employer feed failed', $company->name.' could not refresh.',
                    'admin.employer-feeds.show', [$feed->id]);
            }

            $feed->saveOrFail();
            $run = new EmployerFeedRun;
            $run->forceFill($stats + [
                'revision' => $feed->revision, 'trigger' => $trigger, 'started_at' => $started,
                'finished_at' => now(), 'error' => $error,
            ]);
            $feed->runs()->save($run);

            return $run;
        }, 3);
    }

    private function reconcile(EmployerFeed $feed, array $open): array
    {
        $stats = array_fill_keys(['added', 'changed', 'closed', 'skipped', 'unchanged'], 0);
        $company = $feed->employer;
        $existing = $feed->listings()->withTrashed()->where('employer_id', $company->id)
            ->where(function ($q) use ($open) {
                $q->whereIn('feed_job_id', array_map('strval', array_keys($open)))->orWhereIn('status', [ListingStatus::Published, ListingStatus::Pending]);
            })->orderBy('id')->lockForUpdate()->get()->keyBy('feed_job_id');

        foreach ($existing as $id => $job) {
            if (! isset($open[$id]) && ! $job->trashed() && in_array($job->status, [ListingStatus::Pending, ListingStatus::Published], true)) {
                $job->status = ListingStatus::Archived;
                $job->saveOrFail();
                $stats['closed']++;
            }
        }

        $jobs = $keys = [];
        foreach ($open as $id => $data) {
            $job = $existing->get($id) ?? $company->jobListings()->make();
            // Manual closure, withdrawal, deletion or expiry wins over replay.
            if ($job->exists && ($job->trashed() || ! in_array($job->effectiveStatus(), [ListingStatus::Pending, ListingStatus::Published, ListingStatus::Rejected], true)
                || $job->feed_term_ends_at?->lte(now()))) {
                $stats['skipped']++;

                continue;
            }
            $job->feed_deadline = $data['feed_deadline'];
            unset($data['feed_deadline']);
            $job->fill($data);
            $jobs[$id] = $job;
            $keys[$id] = JobIdentity::key($job, $company->name);
        }

        $taken = $company->jobListings()->whereIn('deduplication_key', array_values($keys))
            ->whereIn('status', [ListingStatus::Draft, ListingStatus::Pending, ListingStatus::Rejected, ListingStatus::Published])
            ->where(fn ($q) => $q->where('status', '!=', ListingStatus::Published)->orWhere('expires_at', '>', now()))
            ->pluck('deduplication_key', 'id')->flip();
        $queued = 0;
        foreach ($jobs as $id => $job) {
            if ($job->exists && ! $job->isDirty()) {
                $stats['unchanged']++;

                continue;
            }
            if (! PlatformSetting::option('posting') || ($taken->has($keys[$id]) && $taken->get($keys[$id]) !== $job->id)) {
                $stats['skipped']++;

                continue;
            }
            $stats[$job->exists ? 'changed' : 'added']++;
            $job->employer_feed_id = $feed->id;
            $job->feed_job_id = (string) $id;
            $job->deduplication_key = $keys[$id];
            $job->submitted_at = now();
            // Corrections to rejected jobs must always go back to a moderator.
            $review = PlatformSetting::option('review_jobs') || $job->status === ListingStatus::Rejected;
            if (! $job->exists && ! $review) {
                // Record submission before publication so first-publication hooks run.
                $job->status = ListingStatus::Pending;
                $job->saveOrFail();
            }
            $job->status = $review ? ListingStatus::Pending : ListingStatus::Published;
            $job->reviewed_by = $job->reviewed_at = $job->review_notes = null;
            if ($review) {
                $queued++;
                $job->published_at = $job->expires_at = null;
            } elseif ($job->feed_term_ends_at) {
                $job->expires_at = $job->feed_term_ends_at->min($job->feed_deadline);
            }
            $job->saveOrFail();
            $taken->put($keys[$id], $job->id);
            if (! $review) {
                ReferralProgram::published($company, $job);
            }
        }

        if ($queued) {
            NoticeCenter::admins(NoticeTopic::JobQueue, 'Feed jobs awaiting review',
                $company->name.' has new or updated jobs ready for review.', 'admin.listings.index', ['status' => 'pending'], $company->user_id);
        }

        return $stats;
    }
}
