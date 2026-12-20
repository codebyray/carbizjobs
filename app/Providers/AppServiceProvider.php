<?php

namespace App\Providers;

use App\Enums\UserStatus;
use App\Models\User;
use App\Services\PlatformSignals;
use Carbon\CarbonImmutable;
use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Auth\Events\Login;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Laravel\Fortify\Events\TwoFactorAuthenticationChallenged;
use Laravel\Fortify\Events\ValidTwoFactorAuthenticationCodeProvided;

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

        Auth::provider('active-users', fn ($app, $config) => (new EloquentUserProvider($app['hash'], $config['model']))
            ->withQuery(fn ($query) => $query->where('status', UserStatus::Active)));

        Event::listen(TwoFactorAuthenticationChallenged::class, function ($event) {
            session()->put('login.version', (int) $event->user->moderation_version);
        });

        // Fortify looks up the challenged user directly when completing the second step.
        Event::listen(ValidTwoFactorAuthenticationCodeProvided::class, function ($event) {
            abort_unless($event->user->status === UserStatus::Active
                && session()->pull('login.version', 0) === (int) $event->user->moderation_version, 403);
        });

        Event::listen(Login::class, function (Login $event) {
            if ($event->guard === 'web' && $event->user instanceof User) {
                session()->put('account_version', (int) $event->user->moderation_version);
                // Keep the profile update timestamp unchanged.
                DB::table('users')->where('id', $event->user->id)->update(['last_login_at' => now()]);
            }
        });

        Queue::looping(PlatformSignals::worker(...));
        Event::listen(ScheduledTaskFinished::class, function ($event) {
            if ($event->task->exitCode === 0) {
                PlatformSignals::task($event->task, true);
            }
        });
        Event::listen(ScheduledTaskFailed::class, fn ($event) => PlatformSignals::task($event->task, false));

        Gate::define('candidate-portal', fn (User $user) => $user->status === UserStatus::Active && $user->hasVerifiedEmail() && $user->hasRole('candidate') && $user->can('candidate.dashboard.view'));

        Gate::define('employer-portal', fn (User $user) => $user->status === UserStatus::Active && $user->hasRole('employer') && $user->can('employer.dashboard.view'));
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
