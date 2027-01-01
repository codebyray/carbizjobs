<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\AccountSecurity;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

final class CheckAccountVersion
{
    public function handle(Request $request, Closure $next): Response
    {
        // A session that predates a restriction must not work again after reinstatement.
        $guard = Auth::guard('web');
        if ($request->session()->has($guard->getName()) && ($user = $guard->user())
            && ! AccountSecurity::valid($user)) {
            $guard->logoutCurrentDevice();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return to_route('login');
        }

        // Email confirmation only grants a short window, even if the password timeout is longer.
        if (session()->has('email_confirmation.expires')
            && (! $guard->user() || ! AccountSecurity::emailConfirmed($guard->user()))) {
            $request->session()->forget(['email_confirmation', 'auth.password_confirmed_at']);
        }

        // Reject stale social challenges before Fortify spends a one-time recovery code.
        if ($request->routeIs('two-factor.login', 'two-factor.login.store') && ($challenge = session('login.connection'))
            && ! AccountSecurity::validSocialChallenge(User::find(session('login.id')), $challenge)) {
            $request->session()->forget('login');

            return to_route('login')->withErrors(['social' => 'This sign-in expired or your account changed. Please sign in again.']);
        }

        return $next($request);
    }
}
