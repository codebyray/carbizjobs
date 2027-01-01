<?php

namespace App\Jobs;

use App\Models\CandidateSearch;
use App\Models\User;
use App\Services\CandidateSearchAlerts;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

final class CheckCandidateSearch implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [60, 300];

    public int $uniqueFor = 3600;

    public function __construct(public int $searchId)
    {
        if (config('queue.default') === 'redis') {
            $this->onQueue(config('queue.connections.redis.alerts_queue'));
        }
    }

    public function uniqueId(): string
    {
        return (string) $this->searchId;
    }

    public function handle(CandidateSearchAlerts $alerts): void
    {
        DB::transaction(function () use ($alerts) {
            $search = CandidateSearch::lockForUpdate()->find($this->searchId);
            if (! $search?->next_check_at || $search->next_check_at->isFuture() || $search->frequency === 'off') {
                return;
            }

            $alerts->check($search, User::findOrFail($search->user_id));
        }, 3);
    }
}
