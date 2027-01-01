<?php

namespace App\Console\Commands;

use App\Jobs\CheckCandidateSearch;
use App\Models\CandidateSearch;
use Illuminate\Console\Command;

final class DispatchCandidateSearchAlerts extends Command
{
    protected $signature = 'candidates:search-alerts {--dry-run : Count due searches without queueing checks}';

    protected $description = 'Queue due employer saved candidate searches';

    public function handle(): int
    {
        $due = CandidateSearch::where('next_check_at', '<=', now())->where('frequency', '!=', 'off');
        $this->info($due->count().' searches due.');
        if (! $this->option('dry-run')) {
            $due->select('id')->eachById(fn ($search) => CheckCandidateSearch::dispatch($search->id));
        }

        return self::SUCCESS;
    }
}
