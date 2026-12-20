<?php

namespace App\Console\Commands;

use App\Jobs\DeliverNotice;
use Illuminate\Console\Command;
use Illuminate\Notifications\DatabaseNotification;

class DeliverNotices extends Command
{
    protected $signature = 'notifications:deliver {--dry-run : Count pending messages only} {--retry : Include messages that exhausted their retries}';

    protected $description = 'Queue pending portal email notifications';

    public function handle(): int
    {
        $query = DatabaseNotification::whereIn('mail_status', $this->option('retry') ? ['pending', 'failed'] : ['pending']);
        $this->info($query->count().' messages awaiting delivery.');
        if (! $this->option('dry-run')) {
            $query->select(['id', 'mail_status'])->eachById(function ($notice) {
                if ($notice->mail_status === 'failed') {
                    DatabaseNotification::whereKey($notice->id)->where('mail_status', 'failed')->update(['mail_status' => 'pending']);
                }
                DeliverNotice::dispatch($notice->id);
            });
        }

        return self::SUCCESS;
    }
}
