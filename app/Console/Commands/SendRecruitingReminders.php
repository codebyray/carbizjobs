<?php

namespace App\Console\Commands;

use App\Services\RecruitingReminders;
use Illuminate\Console\Command;

final class SendRecruitingReminders extends Command
{
    protected $signature = 'recruiting:remind {--dry-run : Count due records without processing them}';

    protected $description = 'Remind interview participants and flag private recruiting follow-ups';

    public function handle(RecruitingReminders $reminders): int
    {
        $preview = $this->option('dry-run');
        $count = $reminders->run($preview);
        $this->info($count.($preview ? ' due records.' : ' new reminders.'));

        return self::SUCCESS;
    }
}
