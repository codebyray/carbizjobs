<?php

namespace App\Console\Commands;

use App\Services\NewHireReminders;
use Illuminate\Console\Command;

final class SendNewHireReminders extends Command
{
    protected $signature = 'hires:remind {--dry-run : Count new reminders without creating notices}';

    protected $description = 'Remind confirmed hires and listing owners about upcoming starts, tasks and check-ins';

    public function handle(NewHireReminders $reminders): int
    {
        $preview = $this->option('dry-run');
        $count = $reminders->run($preview);
        $this->info($count.($preview ? ' eligible' : ' new').' onboarding reminders.');

        return self::SUCCESS;
    }
}
