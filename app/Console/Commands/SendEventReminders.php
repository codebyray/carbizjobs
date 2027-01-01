<?php

namespace App\Console\Commands;

use App\Services\EventReminders;
use Illuminate\Console\Command;

final class SendEventReminders extends Command
{
    protected $signature = 'events:remind {--dry-run : Count due records without processing them}';

    protected $description = 'Remind hosts and confirmed attendees of upcoming hiring events and hosts of due follow-ups';

    public function handle(EventReminders $reminders): int
    {
        $preview = $this->option('dry-run');
        $count = $reminders->run($preview);
        $this->info($count.($preview ? ' due records.' : ' new reminders.'));

        return self::SUCCESS;
    }
}
