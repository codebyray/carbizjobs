<?php

namespace App\Jobs;

use App\Enums\NoticeTopic;
use App\Models\ExternalJob;
use App\Models\JobAlert;
use App\Models\JobListing;
use App\Notifications\JobAlertMatches;
use App\Services\NoticeCenter;
use App\Support\JobFacets;
use App\Support\JobLocation;
use App\Support\JobSearch;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SendJobAlert implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [60, 300];

    public int $uniqueFor = 3600;

    public function __construct(public int $alertId) {}

    public function uniqueId(): string
    {
        return (string) $this->alertId;
    }

    public function handle(): void
    {
        DB::transaction(function () {
            $alert = JobAlert::with('user')->lockForUpdate()->find($this->alertId);
            if (! $alert?->is_enabled || ! $alert->next_check_at || $alert->next_check_at->isFuture()) {
                return;
            }
            if (! $alert->user?->can(['candidate-portal', 'job-alerts.own.view', 'job-alerts.own.create'])) {
                $this->pause($alert);

                return;
            }
            try {
                $criteria = JobSearch::criteria($alert->filters);
            } catch (ValidationException) {
                // A disabled category should never turn a narrow search into a broad email.
                $this->pause($alert);

                return;
            }
            $until = now()->startOfSecond();
            $facets = new JobFacets($criteria);
            $location = new JobLocation($criteria['location'] ?? '', $criteria['radius'] ?? JobLocation::DEFAULT_MILES);
            $feeds = array_keys(array_filter(config('job-feeds'), fn ($feed) => ($feed['alerts'] ?? false) && $feed['driver'] !== 'live'));
            $queries = [
                'direct' => JobListing::visible()->with('employer'),
                'partner' => ExternalJob::visible()->with('source')->whereHas('source', fn ($q) => $q->whereIn('slug', $feeds)),
            ];
            $matches = [];
            foreach ($queries as $kind => $query) {
                // An older posting can be new to our board when a provider first imports it.
                $column = $kind === 'direct' ? 'published_at' : 'external_jobs.created_at';
                $query->where($column, '>=', $alert->last_checked_at ?? $alert->created_at)
                    ->where($column, '<', $until)
                    ->where('apply_url', 'not like', 'https://carbizjobs.invalid/%');
                $jobs = JobSearch::filter($query, $location, $facets, $criteria['q'] ?? '', counts: false)
                    ->limit(10 - count($matches))->get();
                foreach ($jobs as $job) {
                    if (parse_url($job->apply_url, PHP_URL_HOST) === 'carbizjobs.invalid') {
                        continue;
                    }
                    $matches[] = [
                        'title' => $job->title,
                        'company' => $kind === 'direct' ? $job->publicCompanyName() : $job->company_name,
                        'place' => $job->city ? $job->city.', '.$job->state_code : 'Remote · '.implode(', ', $job->eligible_states ?: ['US']),
                        'source' => $kind === 'partner' ? ($job->source->attribution ?: $job->source->name) : null,
                        'affiliate' => $kind === 'partner' && $job->source->isAffiliate(),
                        'url' => $job->publicUrl(),
                    ];
                }
                if (count($matches) === 10) {
                    break;
                }
            }

            if ($matches) {
                NoticeCenter::send($alert->user, NoticeTopic::Matches, 'New jobs match your search',
                    $alert->name.' has new openings. View all matches on the job board.', 'jobs.index', $criteria);
                if (NoticeTopic::Matches->enabled($alert->user, 'mail')) {
                    $alert->user->notifyNow(new JobAlertMatches($alert, $matches, JobSearch::describe($criteria, $facets)));
                    $alert->last_sent_at = $until;
                }
            }
            $alert->last_checked_at = $until;
            $alert->next_check_at = $until->addDays($alert->frequency === 'daily' ? 1 : 7);
            $alert->save();
        });
    }

    private function pause(JobAlert $alert): void
    {
        $alert->is_enabled = false;
        $alert->next_check_at = null;
        $alert->save();
    }
}
