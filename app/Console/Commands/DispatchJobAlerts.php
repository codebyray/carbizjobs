<?php

namespace App\Console\Commands;

use App\Jobs\SendJobAlert;
use App\Models\JobAlert;
use Illuminate\Console\Command;

final class DispatchJobAlerts extends Command
{
    protected $signature = 'jobs:alerts {--dry-run : Count due alerts without sending or queueing mail}';

    protected $description = 'Queue due candidate job alerts';

    public function handle(): int
    {
        $due = JobAlert::where('is_enabled', true)->where('next_check_at', '<=', now());
        $this->info($due->count().' alerts due.');
        if (! $this->option('dry-run')) {
            $due->select('id')->eachById(fn ($alert) => SendJobAlert::dispatch($alert->id));
        }

        return self::SUCCESS;
    }
}
