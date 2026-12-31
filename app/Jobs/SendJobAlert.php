<?php

namespace App\Jobs;

use App\Enums\NoticeTopic;
use App\Enums\UserStatus;
use App\Models\JobAlert;
use App\Models\User;
use App\Notifications\JobAlertMatches;
use App\Services\CandidateDigest;
use App\Services\NoticeCenter;
use App\Support\JobFacets;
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

    public function __construct(public int $alertId)
    {
        if (config('queue.default') === 'redis') {
            $this->onQueue(config('queue.connections.redis.alerts_queue'));
        }
    }

    public function uniqueId(): string
    {
        return (string) $this->alertId;
    }

    public function handle(): void
    {
        $userId = JobAlert::whereKey($this->alertId)->value('user_id');
        if (! $userId) {
            return;
        }

        // Lock before the first snapshot read so overlapping alerts see prior deliveries.
        DB::transaction(function () use ($userId) {
            $user = User::lockForUpdate()->find($userId);
            $alert = JobAlert::where('user_id', $userId)->lockForUpdate()->find($this->alertId);
            if (! $alert?->is_enabled || ! $alert->next_check_at || $alert->next_check_at->isFuture()) {
                return;
            }
            if ($user && $user->status !== UserStatus::Active) {
                return;
            }
            if (! $user?->can(['candidate-portal', 'job-alerts.own.view', 'job-alerts.own.create'])) {
                $this->pause($alert);

                return;
            }
            $until = now()->startOfSecond();
            $following = $alert->employer_id !== null;
            $topic = $following ? NoticeTopic::Following : NoticeTopic::Matches;
            try {
                $criteria = $following ? [] : JobSearch::criteria($alert->filters);
            } catch (ValidationException) {
                $this->pause($alert);

                return;
            }

            $digest = new CandidateDigest($alert, $criteria, $until);
            $inbox = $topic->enabled($user, 'inbox') ? $digest->matches('inbox') : [];
            if ($inbox) {
                if ($following) {
                    $company = $inbox[0]->employer;
                    $sent = NoticeCenter::send($user, $topic, 'New jobs at '.$company->name,
                        'View new openings at this employer you follow.', 'companies.show', ['slug' => $company->profile_slug], context: ['alert_id' => $alert->id]);
                } else {
                    $sent = NoticeCenter::send($user, $topic, 'New jobs match your search',
                        $alert->name.' has new openings. View all matches on the job board.', JobSearch::boardRoute($criteria), $criteria, context: ['alert_id' => $alert->id]);
                }
                if ($sent) {
                    $digest->record('inbox', $inbox);
                }
            }
            $mail = $topic->enabled($user, 'mail') ? $digest->matches('mail') : [];
            if ($mail) {
                $summary = $following ? 'New openings at an employer you follow' : JobSearch::describe($criteria, new JobFacets($criteria));
                $id = $digest->record('mail', $mail);
                $user->notifyNow(new JobAlertMatches($alert, array_map(fn ($job) => CandidateDigest::describe($job, $id), $mail), $summary));
                $alert->last_sent_at = $until;
            }
            // Follows use an exclusive lower bound. Include the cutoff second next time.
            $alert->last_checked_at = $following ? $until->copy()->subSecond() : $until;
            $alert->scheduleNext(afterCheck: true);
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
