<?php

namespace App\Providers;

use App\Enums\SocialProvider;
use App\Enums\UserStatus;
use App\Models\Department;
use App\Models\EmploymentType;
use App\Models\JobCategory;
use App\Models\PushDevice;
use App\Models\State;
use App\Models\User;
use App\Models\ZipCode;
use App\Services\AccountSecurity;
use App\Services\PlatformSignals;
use App\Services\SocialAnalytics;
use App\Support\JobReferenceData;
use Carbon\CarbonImmutable;
use GuzzleHttp\Client;
use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Auth\Events\CurrentDeviceLogout;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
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
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationFailed;
use Laravel\Fortify\Events\ValidTwoFactorAuthenticationCodeProvided;
use Minishlink\WebPush\WebPush;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(WebPush::class, fn () => new WebPush(
            ['VAPID' => config('services.push')],
            client: new Client(['connect_timeout' => 4, 'timeout' => 10, 'allow_redirects' => false]),
        ));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();

        foreach ([Department::class, JobCategory::class, EmploymentType::class, State::class] as $model) {
            $model::saved(fn () => DB::afterCommit(JobReferenceData::forgetFilters(...)));
            $model::deleted(fn () => DB::afterCommit(JobReferenceData::forgetFilters(...)));
        }
        ZipCode::saved(fn () => DB::afterCommit(JobReferenceData::forgetAliases(...)));
        ZipCode::deleted(fn () => DB::afterCommit(JobReferenceData::forgetAliases(...)));

        Auth::provider('active-users', fn ($app, $config) => (new EloquentUserProvider($app['hash'], $config['model']))
            ->withQuery(fn ($query) => $query->where('status', UserStatus::Active)));

        Event::listen(TwoFactorAuthenticationChallenged::class, function ($event) {
            session()->forget('login.connection');
            session()->put('login.version', (int) $event->user->moderation_version);
        });

        // Fortify looks up the challenged user directly when completing the second step.
        Event::listen(ValidTwoFactorAuthenticationCodeProvided::class, function ($event) {
            if ($challenge = session()->pull('login.connection')) {
                abort_unless(AccountSecurity::validSocialChallenge($event->user, $challenge), 403);
                request()->attributes->set('social_provider', $challenge['provider'] ?? null);
            }
            abort_unless($event->user->status === UserStatus::Active
                && session()->pull('login.version', 0) === (int) $event->user->moderation_version, 403);
            request()->attributes->set('verified_login', $event->user->id);
        });

        Event::listen(TwoFactorAuthenticationConfirmed::class, function ($event) {
            session()->put('security_verified', $event->user->id);
        });

        Event::listen(Failed::class, function (Failed $event) {
            if ($event->guard === 'web' && request()->routeIs('login.store')) {
                AccountSecurity::failed($event->user, 'failed');
            }
        });

        Event::listen(TwoFactorAuthenticationFailed::class, fn ($event) => AccountSecurity::failed($event->user, 'challenge-failed'));

        Event::listen([Logout::class, CurrentDeviceLogout::class], function ($event) {
            if ($event->guard === 'web') {
                AccountSecurity::end($event->user);
            }
        });

        Event::listen(Login::class, function (Login $event) {
            if ($event->guard === 'web' && $event->user instanceof User) {
                session()->forget(['social', 'login.connection', 'email_confirmation', 'auth.password_confirmed_at']);
                $outcome = match (true) {
                    Auth::guard('web')->viaRemember() => 'remembered',
                    request()->attributes->get('verified_login') === $event->user->id => 'two-factor',
                    default => request()->attributes->get('social_provider', 'login'),
                };
                AccountSecurity::start($event->user, $outcome);
                if ($provider = request()->attributes->get('social_provider')) {
                    SocialAnalytics::signedIn(SocialProvider::from($provider));
                }
                PushDevice::signedIn($event->user);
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

        $canRecruit = fn (User $user) => $user->hasVerifiedEmail() && $user->can('applications.own.view')
            && ($user->can(['employer-portal', 'jobs.own.view']) || $user->can('candidate-portal'));
        Gate::define('use-interviews', $canRecruit);
        Gate::define('use-offers', $canRecruit);

        Gate::define('use-messages', fn (User $user) => $user->hasVerifiedEmail() && ($user->can('employer-portal') || $user->can(['candidate-portal', 'profile.own.view'])));

        Gate::define('social-sign-in', function (User $user) {
            if ($user->status !== UserStatus::Active) {
                return false;
            }
            if ($user->usesStaffSignIn()) {
                return $user->can('admin.access') && $user->hasVerifiedEmail() && $user->hasPassword()
                    && $user->hasEnabledTwoFactorAuthentication();
            }

            return ($user->hasVerifiedEmail() || ! $user->hasPassword())
                && (($user->hasRole('candidate') && $user->can('candidate.dashboard.view')) || $user->can('employer-portal'));
        });

        Gate::define('manage-connected-accounts', fn (User $user) => $user->hasVerifiedEmail()
            && $user->can('social-sign-in') && (! $user->usesStaffSignIn() || session('security_verified') === $user->id));

        Gate::define('share-referrals', fn (User $user) => $user->hasVerifiedEmail() && ! $user->can('admin.access')
            && ($user->can('candidate-portal') || $user->can(['employer-portal', 'company.own.view'])));

        Gate::define('view-announcements', fn (User $user) => $user->hasVerifiedEmail() && $user->canAny(['candidate-portal', 'employer-portal']));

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
