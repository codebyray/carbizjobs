<?php

namespace App\Console\Commands;

use App\Models\SupportAutomationSetting;
use App\Services\SupportAutomation;
use Illuminate\Console\Command;

final class AutomateSupport extends Command
{
    protected $signature = 'support:automate {--dry-run : Count eligible tickets without changing them or sending notifications}';

    protected $description = 'Process requester reminders, inactivity closures and overdue support alerts';

    public function handle(SupportAutomation $automation): int
    {
        $preview = $this->option('dry-run');
        $counts = $automation->run(SupportAutomationSetting::current(), $preview);
        $this->info(($preview ? 'Eligible' : 'Processed').' tickets · '.$counts['ticket-reminder'].' reminders · '
            .$counts['ticket-auto-closed'].' closures · '.$counts['ticket-overdue'].' overdue alerts');

        return self::SUCCESS;
    }
}
