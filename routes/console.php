<?php

use App\Models\JobSource;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('notifications:remind')->hourly()->withoutOverlapping();

Schedule::command('notifications:deliver')->everyMinute()->withoutOverlapping(5);

Schedule::command('jobs:alerts')->everyFifteenMinutes()->withoutOverlapping();

Schedule::command('jobs:sync')->everySixHours()->withoutOverlapping(45);

Schedule::call(function () {
    JobSource::whereIn('slug', array_keys(config('job-feeds')))->eachById(function ($source) {
        if ($days = $source->settings['retention_days'] ?? null) {
            $cutoff = now()->subDays((int) $days);
            $source->externalJobs()->where(fn ($jobs) => $jobs->where('withdrawn_at', '<=', $cutoff)
                ->orWhere('expires_at', '<=', $cutoff))->delete();
        }
    });
})->dailyAt('03:20')->name('providers:prune')->withoutOverlapping();
