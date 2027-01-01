<?php

namespace App\Http\Controllers;

use App\Enums\NoticeTopic;
use App\Enums\SocialProvider;
use App\Models\AdminAuditEvent;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Services\NoticeCenter;
use App\Services\SocialAnalytics;
use App\Services\SocialIdentity;
use Illuminate\Contracts\View\View;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\RedirectResponse as ProviderRedirect;

final class ConnectedAccountController
{
    private const UNAVAILABLE = 'This account can’t be connected. Choose another account or review your existing connections.';

    public function index(Request $request): View
    {
        $staff = $request->user()->usesStaffSignIn();
        $connections = $request->user()->connectedAccounts()->get()->keyBy(fn ($account) => $account->provider->value);
        $providers = array_filter(SocialProvider::cases(), fn ($provider) => $provider->available('connect', $staff) || $connections->has($provider->value));
        $usable = $connections->filter(fn ($account) => $account->staff === $staff && $account->provider->available('login', $staff));
        $protected = ! $request->user()->hasPassword() && $usable->count() === 1 ? $usable->first()->id : null;
        $pending = $request->session()->get('social.review');
        if (! $this->current($request, $pending) || ! SocialProvider::from($pending['provider'])->available('connect', $staff)) {
            $request->session()->forget('social.review');
            $pending = null;
        }

        unset($pending['subject_hash']);

        return view('connected-accounts', compact('providers', 'connections', 'pending', 'protected', 'staff'));
    }

    public function start(Request $request, SocialProvider $provider): ProviderRedirect
    {
        $staff = $request->user()->usesStaffSignIn();
        abort_unless($provider->available('connect', $staff), 404);
        if ($request->user()->connectedAccounts()->where('provider', $provider)->exists()) {
            return $this->error(self::UNAVAILABLE);
        }

        $request->session()->forget(['social', 'state', 'code_verifier']);
        $request->session()->put('social.flow', [
            'intent' => 'connect', 'staff' => $staff, 'provider' => $provider->value, 'user' => $request->user()->id,
            'version' => (int) $request->user()->moderation_version, 'expires' => now()->addMinutes(10)->timestamp,
        ]);

        return SocialIdentity::redirect($provider, $request);
    }

    public function confirm(Request $request): RedirectResponse
    {
        $pending = $request->session()->pull('social.review');
        if (! $this->current($request, $pending) || ! is_string($request->input('nonce'))
            || ! hash_equals($pending['nonce'], $request->input('nonce'))) {
            return $this->error('This review expired. Start the connection again.');
        }
        if ($request->input('action') !== 'connect') {
            return to_route('security.connections.index')->with('notice', 'Connection cancelled.');
        }

        $provider = SocialProvider::from($pending['provider']);
        try {
            DB::transaction(function () use ($request, $pending, $provider) {
                PlatformSetting::lockForConnections();
                $user = $this->lockUser($request);
                $staff = $user->usesStaffSignIn();
                abort_unless(($pending['staff'] ?? false) === $staff && $provider->available('connect', $staff), 404);
                $account = $user->connectedAccounts()->forceCreate([
                    'staff' => $staff,
                    'provider' => $provider, 'subject_hash' => $pending['subject_hash'], 'display_hint' => $pending['hint'],
                ]);
                AdminAuditEvent::socialConnection($user, $account, true);
                $this->notify($user, $provider, 'connected');
            });
        } catch (UniqueConstraintViolationException) {
            // Another account or tab may have confirmed the same connection during review.
            return $this->error(self::UNAVAILABLE);
        }

        SocialAnalytics::linked($provider);

        return to_route('security.connections.index')->with('notice', $provider->label().' connected.');
    }

    public function destroy(Request $request, int $connection): RedirectResponse
    {
        return DB::transaction(function () use ($request, $connection) {
            PlatformSetting::lockForConnections();
            $user = $this->lockUser($request);
            $account = $user->connectedAccounts()->lockForUpdate()->findOrFail($connection);
            // The user lock serializes two disconnects so both cannot remove the last option.
            if (! $user->hasPassword() && ! $account->staff && $account->provider->available()
                && ! $user->connectedAccounts()->whereKeyNot($account->id)->lockForUpdate()->get()
                    ->contains(fn ($other) => ! $other->staff && $other->provider->available())) {
                return $this->error('Add a password or connect another available provider before removing your last sign-in method.');
            }
            AdminAuditEvent::socialConnection($user, $account, false);
            $account->delete();
            $this->notify($user, $account->provider, 'disconnected');

            return to_route('security.connections.index')->with('notice', $account->provider->label().' disconnected.');
        });
    }

    private function current(Request $request, ?array $state): bool
    {
        return $state && ($state['staff'] ?? false) === $request->user()->usesStaffSignIn()
            && $state['user'] === $request->user()->id
            && $state['version'] === (int) $request->user()->moderation_version
            && $state['expires'] > now()->timestamp;
    }

    private function lockUser(Request $request): User
    {
        $user = User::lockForUpdate()->findOrFail($request->user()->id);
        abort_unless($user->can('manage-connected-accounts') && (int) $user->moderation_version === (int) $request->user()->moderation_version, 403);

        return $user;
    }

    private function notify(User $user, SocialProvider $provider, string $action): void
    {
        NoticeCenter::send($user, NoticeTopic::Security, $provider->label().' account '.$action,
            'If you didn’t make this change, review your connected accounts and active sessions.', 'security.edit');
    }

    private function error(string $message): RedirectResponse
    {
        return to_route('security.connections.index')->withErrors(['connection' => $message]);
    }
}
