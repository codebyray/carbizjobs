<?php

namespace App\Http\Controllers;

use App\Enums\SocialProvider;
use App\Models\ConnectedAccount;
use App\Models\EarlyAccessInvitation;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Services\SocialIdentity;
use App\Services\SocialRegistration;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\LoginResponse;
use Laravel\Fortify\Events\TwoFactorAuthenticationChallenged;
use Symfony\Component\HttpFoundation\RedirectResponse as ProviderRedirect;
use Throwable;

final class SocialAuthController
{
    public function start(Request $request, SocialProvider $provider, string $intent): ProviderRedirect
    {
        abort_unless($provider->canStart($intent), 404);
        $grant = $request->session()->get(EarlyAccessInvitation::SESSION);
        if ($intent === 'register') {
            abort_unless(SocialRegistration::allowed($grant), 403);
        }

        $request->session()->forget(['social', 'state', 'code_verifier', 'login', 'auth.password_confirmed_at']);
        $request->session()->put('social.flow', [
            'intent' => $intent, 'provider' => $provider->value, 'grant' => $grant,
            'role' => in_array($request->input('role'), EarlyAccessInvitation::ROLES, true) ? $request->input('role') : null,
            'expires' => now()->addMinutes(10)->timestamp,
        ]);

        return SocialIdentity::redirect($provider, $request);
    }

    public function callback(Request $request, SocialProvider $provider): RedirectResponse|LoginResponse
    {
        // Consume the initiating intent once. Never redirect a guest through url.intended with a code.
        $request->server->set('QUERY_STRING', '');
        $flow = $request->session()->pull('social.flow');
        $user = $request->user();
        $staff = $user?->usesStaffSignIn() ?? false;
        $connecting = ($flow['intent'] ?? null) === 'connect';
        $registering = ($flow['intent'] ?? null) === 'register';
        $return = $user ? to_route('security.connections.index') : to_route('login');
        if (! $user && $registering && $flow['grant'] === session(EarlyAccessInvitation::SESSION)) {
            $return = to_route('register', $flow['grant'] ? ['invited' => 1] : []);
        }
        $key = $user ? 'connection' : 'social';

        try {
            if ($user) {
                abort_unless($user->can('manage-connected-accounts'), 403);
            }
            if (! $flow || $connecting !== (bool) $user || $flow['expires'] <= now()->timestamp
                || $flow['provider'] !== $provider->value || ! $provider->canStart($flow['intent'], $staff)
                || ($connecting && (($flow['staff'] ?? false) !== $staff || $flow['user'] !== $user->id || $flow['version'] !== (int) $user->moderation_version))
                || ($registering && ($flow['grant'] !== session(EarlyAccessInvitation::SESSION) || ! SocialRegistration::allowed($flow['grant'])))
                || $request->has('error') || ! is_string($request->query('code')) || blank($request->query('code'))) {
                return $return->withErrors([$key => 'The request was cancelled or expired. Please try again.']);
            }

            try {
                $identity = SocialIdentity::resolve($provider, $request);
            } catch (Throwable) {
                // Provider exceptions can contain tokens or profile data.
                return $return->withErrors([$key => 'We couldn’t verify that account. Please try again.']);
            }
        } finally {
            $request->session()->forget(['state', 'code_verifier']);
            $request->query->replace([]);
        }

        // A policy can change while waiting for the external identity exchange.
        $request->attributes->remove(PlatformSetting::class);
        if (! $provider->canStart($flow['intent'], $staff)) {
            return $return->withErrors([$key => 'This sign-in option is no longer available. Please choose another method.']);
        }

        $account = $identity->account();
        if ($connecting) {
            if ($account) {
                return $return->withErrors(['connection' => 'This account can’t be connected. Choose another account or review your existing connections.']);
            }

            $request->session()->put('social.review', [
                'provider' => $provider->value, 'subject_hash' => $identity->subjectHash,
                'hint' => $identity->hint, 'staff' => $staff, 'user' => $user->id, 'version' => $flow['version'],
                'nonce' => Str::random(48), 'expires' => now()->addMinutes(5)->timestamp,
            ]);

            return $return;
        }

        if ($registering) {
            if ($account) {
                return to_route('login')->withErrors(['social' => 'That provider account is already connected. Please sign in.']);
            }

            SocialRegistration::stage($identity, $flow['grant']);

            return to_route('register', array_filter(['social' => 1, 'invited' => $flow['grant'] ? 1 : null, 'role' => $flow['role']]));
        }

        $member = $account ? User::find($account->user_id) : null;
        if (! $member || ! $account->permitsLogin($member)) {
            return $return->withErrors(['social' => 'We couldn’t sign you in. Try another sign-in method or recover access using your account email. Existing members can connect a provider in Account security.']);
        }

        return $this->signIn($request, $member, $account);
    }

    private function signIn(Request $request, User $member, ConnectedAccount $account): RedirectResponse|LoginResponse
    {
        $request->session()->forget(['login', 'auth.password_confirmed_at']);
        if ($member->hasEnabledTwoFactorAuthentication()) {
            $request->session()->put(['login.id' => $member->id, 'login.remember' => false]);
            TwoFactorAuthenticationChallenged::dispatch($member);
            $request->session()->put('login.connection', ['id' => $account->id, 'provider' => $account->provider->value, 'expires' => now()->addMinutes(5)->timestamp]);

            return to_route('two-factor.login');
        }

        $request->attributes->set('social_provider', $account->provider->value);
        Auth::guard('web')->login($member);
        $request->session()->regenerate();

        return $member->hasVerifiedEmail() ? app(LoginResponse::class) : to_route('verification.notice');
    }
}
