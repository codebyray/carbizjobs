<?php

namespace App\Console\Commands;

use App\Services\LaunchReadiness;
use Illuminate\Console\Command;

final class LaunchCheck extends Command
{
    protected $signature = 'jobs:launch-check {--json : Print a machine-readable report}';

    protected $description = 'Check production prerequisites without changing data or contacting external services';

    public function handle(LaunchReadiness $readiness): int
    {
        $report = $readiness->report();
        if ($this->option('json')) {
            $this->line(json_encode($report, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
        } else {
            foreach ($report['checks'] as $row) {
                match ($row['status']) {
                    'passed' => $this->info('[OK] '.$row['label']),
                    'review' => $this->warn('[REVIEW] '.$row['label'].' · '.$row['action']),
                    'blocked' => $this->error('[CHECK] '.$row['label'].' · '.$row['action']),
                };
            }
            $this->line('Run health:check after starting workers and the scheduler. Verify DNS, email delivery and payment flows separately.');
        }

        return $report['ready'] ? self::SUCCESS : self::FAILURE;
    }
}
