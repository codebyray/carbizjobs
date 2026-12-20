<?php

namespace App\Http\Middleware;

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
            && $request->session()->get('account_version', 0) !== (int) $user->moderation_version) {
            $guard->logoutCurrentDevice();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return to_route('login');
        }

        return $next($request);
    }
}
