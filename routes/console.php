<?php

use App\Actions\ModerateAccount;
use App\Jobs\RefreshEmployerFeed;
use App\Models\EmployerFeed;
use App\Models\JobSource;
use App\Models\LoginActivity;
use App\Models\SupportTicket;
use App\Services\BusinessVerificationMaintenance;
use App\Services\PlatformHealth;
use App\Services\PlatformSignals;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::call(fn () => PlatformSignals::record('scheduler'))->everyMinute()->name('health:heartbeat');

if (config('queue.default') === 'redis') {
    Schedule::command('horizon:snapshot')->name('horizon:snapshot')->everyFiveMinutes()->withoutOverlapping(5);
}

Schedule::command('support:automate')->name('support:automate')->everyFifteenMinutes()->withoutOverlapping();

Schedule::call(fn () => SupportTicket::purgeUnverified())->name('support:purge-unverified')->hourly()->withoutOverlapping();

Schedule::command('auth:clear-resets')->hourly()->withoutOverlapping();

Schedule::call(fn () => DB::table('candidate_suggestion_days')->where('shown_on', '<', today('UTC')->subDays(364))->delete())
    ->dailyAt('03:35')->name('candidate-suggestions:prune')->withoutOverlapping();

Schedule::call(fn () => app(BusinessVerificationMaintenance::class)->run())
    ->name('employers:verification-maintenance')->dailyAt('09:15')->withoutOverlapping();

Schedule::call(fn () => LoginActivity::pruneHistory())->name('accounts:prune-history')->daily()->withoutOverlapping();

Schedule::command('admins:weekly-digest')->name('admins:weekly-digest')->timezone('America/New_York')->weeklyOn(1, '08:00')->withoutOverlapping();

Schedule::command('employers:weekly-digest')->name('employers:weekly-digest')->timezone('America/New_York')->weeklyOn(1, '09:00')->withoutOverlapping();
Schedule::command('candidates:weekly-digest')->name('candidates:weekly-digest')->timezone('America/New_York')->weeklyOn(1, '09:15')->withoutOverlapping();
Schedule::command('candidates:monthly-digest')->name('candidates:monthly-digest')->timezone('America/New_York')->monthlyOn(1, '09:00')->withoutOverlapping();

Schedule::command('recruiting:remind-applicants')->name('recruiting:daily-applicants')
    ->dailyAt('09:00')->timezone('America/New_York')->withoutOverlapping(30);
Schedule::command('recruiting:remind-applicants --weekly')->name('recruiting:weekly-applicants')
    ->weeklyOn(1, '08:30')->timezone('America/New_York')->withoutOverlapping(30);
Schedule::command('recruiting:remind')->name('recruiting:remind')->everyFiveMinutes()->withoutOverlapping(10);
Schedule::command('events:remind')->name('events:remind')->everyFiveMinutes()->withoutOverlapping(10);

Schedule::command('hires:remind')->name('hires:remind')->hourly()->withoutOverlapping(55);
Schedule::command('onboarding:remind')->name('onboarding:remind')->timezone('UTC')->dailyAt('15:00')->withoutOverlapping(30);

Schedule::command('listings:maintain')->name('listings:maintain')->hourly()->withoutOverlapping(45);
Schedule::command('notifications:remind')->name('notifications:remind')->hourly()->withoutOverlapping();

Schedule::call(fn () => app(ModerateAccount::class)->expireDue())
    ->name('accounts:reinstate')->everyMinute()->withoutOverlapping(5);
Schedule::command('notifications:deliver')->name('notifications:deliver')->everyMinute()->withoutOverlapping(5);

Schedule::command('plans:sync')->everyFifteenMinutes()->name('plans:sync')->withoutOverlapping(30);

Schedule::command('candidates:search-alerts')->name('candidates:search-alerts')->everyMinute()->withoutOverlapping(10);

Schedule::command('jobs:alerts')->name('jobs:alerts')->everyMinute()->withoutOverlapping(10);

Schedule::call(function () {
    $cutoff = now()->startOfDay()->subDays(179);
    foreach (['listing_events', 'external_job_events', 'job_alert_sends', 'conversion_visits', 'marketing_visits', 'application_origins'] as $table) {
        DB::table($table)->where('created_at', '<', $cutoff)->delete();
    }
    foreach (['launch_activity_days', 'verification_activity_days', 'distribution_days', 'portfolio_activity_days', 'employer_discovery_days'] as $table) {
        DB::table($table)->where('active_on', '<', $cutoff->toDateString())->delete();
    }
    DB::table('candidate_interests')->whereNotNull('application_submission_id')->where('created_at', '<', $cutoff)
        ->update(['application_submission_id' => null]);
    // Keep duplicate protection after the analytics window closes.
    foreach (['job_alert_deliveries', 'external_job_alert_deliveries'] as $table) {
        DB::table($table)->where('clicked_at', '<', $cutoff)->update(['clicked_at' => null]);
    }
    DB::table('job_alert_deliveries')->where('applied_at', '<', $cutoff)->update(['applied_at' => null]);
})->dailyAt('03:40')->name('listing-events:prune')->withoutOverlapping();

Schedule::call(fn () => DB::table('expired_listing_terms')->where('expired_at', '<', now('UTC')->startOfDay()->subDays(179))->delete())
    ->dailyAt('03:50')->name('expired-terms:prune')->withoutOverlapping();

Schedule::call(fn () => DB::table('search_daily_totals')
    ->where('day', '<', now('UTC')->subDays(179)->toDateString())->delete())
    ->dailyAt('03:45')->name('search-demand:prune')->withoutOverlapping();

Artisan::command('employer-feeds:sync', function () {
    EmployerFeed::where('status', 'active')->eachById(function (EmployerFeed $feed) {
        RefreshEmployerFeed::dispatch($feed->id, $feed->revision, 'scheduled');
    });
})->purpose('Queue approved employer feeds for synchronization');

Schedule::command('employer-feeds:sync')->everySixHours()->withoutOverlapping(15);

Schedule::command('jobs:sync --scheduled')->name('jobs:sync')->everySixHours()->withoutOverlapping(45);

Schedule::call(function () {
    JobSource::whereIn('slug', array_keys(config('job-feeds')))->eachById(function ($source) {
        if ($days = $source->settings['retention_days'] ?? null) {
            $cutoff = now()->subDays((int) $days);
            $source->externalJobs()->where(fn ($jobs) => $jobs->where('withdrawn_at', '<=', $cutoff)
                ->orWhere('expires_at', '<=', $cutoff))->delete();
        }
    });
})->dailyAt('03:20')->name('providers:prune')->withoutOverlapping();

Schedule::call(fn () => app(PlatformHealth::class)->notify())
    ->everyFiveMinutes()->name('health:monitor')->withoutOverlapping(5);
