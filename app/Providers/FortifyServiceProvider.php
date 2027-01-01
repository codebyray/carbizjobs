<?php

namespace App\Providers;

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\ResetUserPassword;
use App\Http\Responses\PasswordResetLinkResponse;
use App\Models\EarlyAccessInvitation;
use App\Models\PlatformSetting;
use App\Services\ConversionVisits;
use App\Services\SocialRegistration;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\FailedPasswordResetLinkRequestResponse;
use Laravel\Fortify\Contracts\SuccessfulPasswordResetLinkRequestResponse;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(SuccessfulPasswordResetLinkRequestResponse::class, PasswordResetLinkResponse::class);
        $this->app->bind(FailedPasswordResetLinkRequestResponse::class, PasswordResetLinkResponse::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureActions();
        $this->configureViews();
        $this->configureRateLimiting();

        Event::listen(Registered::class, function (Registered $event) {
            rescue(fn () => ConversionVisits::completed(request(), $event->user->hasRole('employer')));
        });

        VerifyEmail::toMailUsing(fn ($user, string $url) => (new MailMessage)
            ->subject('Verify your Car Business Jobs email')
            ->action('Verify email address', $url)
            ->markdown('mail.account', ['verify' => true, 'minutes' => config('auth.verification.expire', 60)]));

        ResetPassword::toMailUsing(fn ($user, string $token) => (new MailMessage)
            ->subject($user->hasPassword() ? 'Reset your Car Business Jobs password' : 'Recover your Car Business Jobs account')
            ->action($user->hasPassword() ? 'Reset password' : 'Set a password', route('password.reset', ['token' => $token, 'email' => $user->getEmailForPasswordReset()]))
            ->markdown('mail.account', [
                'verify' => false,
                'firstPassword' => ! $user->hasPassword(),
                'minutes' => config('auth.passwords.'.config('auth.defaults.passwords').'.expire'),
            ]));
    }

    /**
     * Configure Fortify actions.
     */
    private function configureActions(): void
    {
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::createUsersUsing(CreateNewUser::class);
    }

    /**
     * Configure Fortify views.
     */
    private function configureViews(): void
    {
        Fortify::loginView(fn () => view('pages::auth.login'));
        Fortify::verifyEmailView(fn () => view('pages::auth.verify-email'));
        Fortify::twoFactorChallengeView(fn () => view('pages::auth.two-factor-challenge'));
        Fortify::confirmPasswordView(function (Request $request) {
            if ($request->user()->hasPassword()) {
                return view('pages::auth.confirm-password');
            }

            return $request->user()->hasVerifiedEmail() ? view('pages::auth.confirm-email') : to_route('verification.notice');
        });
        Fortify::registerView(function (Request $request) {
            $invitation = null;
            if ($request->boolean('invited')) {
                $invitation = EarlyAccessInvitation::grant($request->session()->get(EarlyAccessInvitation::SESSION));
                if (! $invitation || PlatformSetting::registrationMode($invitation->role) === 'paused') {
                    return to_route('early-access')->withErrors(['invitation' => EarlyAccessInvitation::INVALID]);
                }
            } else {
                $request->session()->forget(EarlyAccessInvitation::SESSION);
            }

            $modes = PlatformSetting::registrationModes();
            $open = $invitation ? [$invitation->role] : array_keys($modes, 'open', true);
            $waiting = $invitation ? [] : array_keys($modes, 'invite', true);
            $role = $invitation?->role ?? $request->query('role');
            if (in_array($role, $waiting, true)) {
                return to_route('early-access', ['role' => $role]);
            }
            if ($open) {
                rescue(fn () => ConversionVisits::registration($request, $role === 'employer' && in_array('employer', $open, true)));
            }

            $signup = null;
            if ($request->boolean('social')) {
                $signup = SocialRegistration::form();
                if (! $signup) {
                    return to_route('register', $invitation ? ['invited' => 1] : [])->withErrors(['social' => SocialRegistration::EXPIRED]);
                }
            } else {
                $request->session()->forget('social.signup');
            }

            return view('pages::auth.register', compact('invitation', 'open', 'waiting', 'signup'));
        });

        Fortify::resetPasswordView(fn () => view('pages::auth.reset-password'));
        Fortify::requestPasswordResetLinkView(fn () => view('pages::auth.forgot-password'));
    }

    /**
     * Configure rate limiting.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('account-forms', function (Request $request) {
            $limit = match ($request->route()->getName()) {
                'register.store', 'password.email' => 5,
                'password.update' => 10,
                default => null,
            };

            return $limit ? Limit::perMinute($limit)->by($request->route()->getName().'|'.$request->ip()) : Limit::none();
        });

        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by($request->session()->get('login.id'));
        });

        RateLimiter::for('login', function (Request $request) {
            $username = $request->input(Fortify::username());
            $key = is_string($username) ? Str::transliterate(Str::lower($username)) : '';

            return [
                Limit::perMinute(30)->by('ip:'.$request->ip()),
                Limit::perMinute(5)->by('login:'.$key.'|'.$request->ip()),
            ];
        });
    }
}
