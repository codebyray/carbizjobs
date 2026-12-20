<?php

namespace App\Providers;

use App\Models\User;
use App\Services\PlatformSignals;
use Carbon\CarbonImmutable;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();

        Queue::looping(PlatformSignals::worker(...));
        Event::listen(ScheduledTaskFinished::class, function ($event) {
            if ($event->task->exitCode === 0) {
                PlatformSignals::task($event->task, true);
            }
        });
        Event::listen(ScheduledTaskFailed::class, fn ($event) => PlatformSignals::task($event->task, false));

        Gate::define('candidate-portal', fn (User $user) => $user->hasVerifiedEmail() && $user->hasRole('candidate') && $user->can('candidate.dashboard.view'));

        Gate::define('employer-portal', fn (User $user) => $user->hasRole('employer') && $user->can('employer.dashboard.view'));
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
