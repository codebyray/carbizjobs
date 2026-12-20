<?php

namespace App\Console\Commands;

use App\Services\PlatformHealth;
use Illuminate\Console\Command;

final class CheckPlatformHealth extends Command
{
    protected $signature = 'health:check';

    protected $description = 'Read operational checks without sending alerts or triggering background tasks';

    public function handle(PlatformHealth $health): int
    {
        $snapshot = $health->snapshot();
        foreach (['checks', 'tasks', 'feeds', 'reviews'] as $section) {
            foreach ($snapshot[$section] as $check) {
                $this->line("[{$check['state']}] {$check['label']} · {$check['detail']}");
            }
        }

        return $snapshot['issues'] ? self::FAILURE : self::SUCCESS;
    }
}
