<?php

namespace App\Services;

use App\Enums\NoticeTopic;
use App\Models\AdminAuditEvent;
use App\Models\LoginActivity;
use App\Models\PushDevice;
use App\Models\User;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class AccountSecurity
{
    // Only this independent record key survives Fortify's session ID rotations.
    public static function start(User $user, string $outcome): void
    {
        $activity = self::record($user, $outcome, true);
        session()->put([
            'account_version' => (int) $user->moderation_version,
            'security_session' => $activity->id,
            'security_verified' => $outcome === 'two-factor' ? $user->id : null,
        ]);
    }

    public static function valid(User $user): bool
    {
        if (session('account_version', 0) !== (int) $user->moderation_version) {
            return false;
        }
        if (! session()->has('security_session')) {
            // Pre-deployment Redis sessions join once, without generating a sign-in alert.
            self::start($user, 'existing');

            return true;
        }

        $query = LoginActivity::activeFor($user)->whereKey(session('security_session'));
        $last = $query->value('last_active_at');
        if (! $last) {
            return false;
        }
        if ($last->lte(now()->subMinute())) {
            // Concurrent requests can see the same activity time. A zero-row update
            // can mean another request touched the session, or that it was revoked.
            return (clone $query)->where('last_active_at', $last)->update(['last_active_at' => now()]) === 1
                || $query->exists();
        }

        return true;
    }

    public static function emailConfirmed(User $user): bool
    {
        return ! $user->hasPassword() && session('email_confirmation.user') === $user->id
            && session('email_confirmation.version') === (int) $user->moderation_version
            && session('email_confirmation.email') === $user->email
            && session('email_confirmation.expires', 0) > now()->timestamp
            && $user->can('manage-connected-accounts');
    }

    public static function requireEmailConfirmation(User $user): void
    {
        if (! $user->hasPassword() && ! self::emailConfirmed($user)) {
            abort(403, 'Confirm your email in Account security before continuing.');
        }
    }

    public static function validSocialChallenge(?User $user, array $challenge): bool
    {
        return $user && $challenge['expires'] > now()->timestamp
            && session('login.version') === (int) $user->moderation_version
            && $user->hasEnabledTwoFactorAuthentication()
            && $user->connectedAccounts()->find($challenge['id'])?->permitsLogin($user);
    }

    public static function changePassword(User $user, string $password, bool $keepCurrent, bool $disconnectProviders = false): void
    {
        DB::transaction(function () use ($user, $password, $keepCurrent, $disconnectProviders) {
            $account = User::lockForUpdate()->findOrFail($user->id);
            if ($user->email !== $account->email || $user->password !== $account->password || (int) $user->moderation_version !== $account->moderation_version) {
                throw ValidationException::withMessages(['password' => 'This account changed. Please sign in again.']);
            }

            // Advance only the confirmed device before the version change ends older sessions.
            if ($keepCurrent && session()->has('security_session')) {
                $updated = LoginActivity::activeFor($account)->whereKey(session('security_session'))
                    ->update(['version' => $account->moderation_version + 1]);
                abort_unless($updated, 403);
            }
            $first = ! $account->hasPassword();
            if ($first && $keepCurrent) {
                self::requireEmailConfirmation($account);
            }
            $account->password = $password;
            $account->moderation_version++;
            $account->setRememberToken(null);
            $account->saveOrFail();
            if ($disconnectProviders && ($links = $account->connectedAccounts()->lockForUpdate()->get())->isNotEmpty()) {
                foreach ($links as $link) {
                    AdminAuditEvent::socialConnection($account, $link, false, recovery: true);
                    $link->delete();
                }
                NoticeCenter::send($account, NoticeTopic::Security, 'Social sign-ins disconnected',
                    'Your connected sign-in methods were removed during password recovery. You can reconnect them in Account security.', 'security.edit');
            }
            if ($first) {
                NoticeCenter::send($account, NoticeTopic::Security, 'Password added to your account',
                    'You can now sign in with your email and password. If you didn’t do this, reset your password and review your connected accounts.', 'security.edit');
            }
        });

        $user->refresh();
        if ($keepCurrent) {
            session()->put('account_version', $user->moderation_version);
            session()->forget(['email_confirmation', 'social']);
            session()->passwordConfirmed();
        }
    }

    public static function end(?User $user): void
    {
        if ($user && ($id = session()->pull('security_session'))) {
            PushDevice::where('user_id', $user->id)->where('activity_id', $id)->delete();
            LoginActivity::whereKey($id)->where('user_id', $user->id)->whereNull('ended_at')
                ->update(['ended_at' => now(), 'end_reason' => 'Signed out']);
        }
        if (request()->hasCookie(PushDevice::COOKIE)) {
            Cookie::queue(Cookie::forget(PushDevice::COOKIE));
        }
        session()->forget('security_verified');
    }

    public static function failed(?User $user, string $outcome): void
    {
        self::record($user, $outcome, false);
    }

    private static function record(?User $user, string $outcome, bool $success): LoginActivity
    {
        return DB::transaction(function () use ($user, $outcome, $success) {
            $account = $user ? User::lockForUpdate()->findOrFail($user->id) : null;
            $activity = new LoginActivity;
            $activity->user_id = $account?->id;
            $activity->device = self::device(request()->userAgent() ?? '');
            $activity->ip = request()->ip();
            $activity->outcome = $outcome;
            $activity->created_at = now();
            if ($success) {
                $activity->version = (int) $user->moderation_version;
                $activity->last_active_at = now();
            }

            if ($account && $outcome !== 'existing') {
                $history = LoginActivity::where('user_id', $account->id);
                if ($success) {
                    $previous = $history->whereNotNull('last_active_at')->where('created_at', '>=', now()->subDays(90));
                    if ($previous->exists() && ! $previous->where('device', $activity->device)->exists()) {
                        $activity->alerted = NoticeCenter::send($account, NoticeTopic::Security, 'New sign-in detected',
                            "We saw a sign-in using {$activity->device}. If this wasn’t you, change your password and review your sessions.", 'security.edit');
                    }
                } else {
                    $failed = $history->whereNull('last_active_at');
                    if ((clone $failed)->where('created_at', '>=', now()->subMinutes(15))->count() >= 4
                        && ! $failed->where('alerted', true)->where('created_at', '>=', now()->subHour())->exists()) {
                        $activity->alerted = NoticeCenter::send($account, NoticeTopic::Security, 'Repeated unsuccessful sign-ins',
                            'At least five sign-in attempts failed within 15 minutes. Review your sessions and change your password if needed.', 'security.edit');
                    }
                }
            }
            $activity->save();

            return $activity;
        });
    }

    // Coarse labels only. Do not persist raw user agents or use them to authorize a device.
    public static function device(string $agent): string
    {
        $browser = match (true) {
            str_contains($agent, 'Edg') => 'Edge',
            str_contains($agent, 'OPR/') => 'Opera',
            str_contains($agent, 'Firefox/') || str_contains($agent, 'FxiOS/') => 'Firefox',
            str_contains($agent, 'Chrome/') || str_contains($agent, 'CriOS/') => 'Chrome',
            str_contains($agent, 'Safari/') => 'Safari',
            default => 'Unknown browser',
        };
        $os = match (true) {
            str_contains($agent, 'Android') => 'Android',
            str_contains($agent, 'iPhone') => 'iPhone',
            str_contains($agent, 'iPad') => 'iPad',
            str_contains($agent, 'Windows') => 'Windows',
            str_contains($agent, 'Macintosh') => 'macOS',
            str_contains($agent, 'Linux') => 'Linux',
            default => null,
        };

        return $os ? "$browser on $os" : $browser;
    }
}
