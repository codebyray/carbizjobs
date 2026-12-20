<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

final class RequireStaffTwoFactor
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user->staff_two_factor_required) {
            return $next($request);
        }

        if (! $user->hasEnabledTwoFactorAuthentication()) {
            return to_route('security.edit');
        }

        // Remember-me restorations and sessions opened before enrollment must challenge again.
        if ($request->session()->get('security_verified') !== $user->id) {
            Auth::guard('web')->logoutCurrentDevice();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return to_route('login')->withErrors(['email' => 'Sign in with two-factor authentication to access administration.']);
        }

        return $next($request);
    }
}
