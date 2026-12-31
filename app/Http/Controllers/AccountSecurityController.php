<?php

namespace App\Http\Controllers;

use App\Enums\NoticeTopic;
use App\Enums\UserStatus;
use App\Models\AdminAuditEvent;
use App\Models\LoginActivity;
use App\Models\PushDevice;
use App\Models\User;
use App\Services\NoticeCenter;
use App\Support\AuditLog;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class AccountSecurityController
{
    public function history(Request $request): View
    {
        return $this->page($request, null);
    }

    public function mine(Request $request): View
    {
        return $this->page($request, $request->user(), true);
    }

    public function show(Request $request, User $user): View
    {
        return $this->page($request, $user);
    }

    private function page(Request $request, ?User $account, bool $personal = false): View
    {
        $filter = $request->validate(['result' => 'nullable|in:success,failed'])['result'] ?? null;
        $history = LoginActivity::query()->where('created_at', '>=', now()->subDays(90))
            ->when($account, fn ($q) => $q->where('user_id', $account->id), fn ($q) => $q->with('user:id,name'))
            ->when($filter === 'failed', fn ($q) => $q->whereNull('last_active_at'))
            ->when($filter === 'success', fn ($q) => $q->whereNotNull('last_active_at'))
            ->latest('id')->paginate(15)->withQueryString();

        $sessions = $account ? LoginActivity::activeFor($account)->latest('last_active_at')->get() : collect();
        $canManage = $account && ($personal || $this->canManage($request->user(), $account));

        return view('account-security', compact('account', 'personal', 'history', 'sessions', 'filter', 'canManage'));
    }

    private function canManage(User $actor, User $account): bool
    {
        if ($actor->is($account) || $actor->status !== UserStatus::Active || ! $actor->hasVerifiedEmail()
            || ! $actor->can(['admin.access', 'users.view', 'users.security'])) {
            return false;
        }

        return ! ($account->hasRole('admin') || $account->can('admin.access'))
            || ($actor->hasRole('admin') && $actor->can('roles.manage'));
    }

    public function revoke(Request $request): RedirectResponse
    {
        $data = $request->validate(['activity' => 'required|integer|min:1']);
        DB::transaction(function () use ($request, $data) {
            $user = User::lockForUpdate()->findOrFail($request->user()->id);
            $this->revokeOne($user, (int) $data['activity']);
            $user->saveOrFail();
        });

        return to_route('security.sessions')->with('notice', 'Session revoked.');
    }

    private function revokeOne(User $user, int $id): void
    {
        $session = LoginActivity::activeFor($user)->whereKey($id)->lockForUpdate()->first();
        if (! $session || $id === session('security_session')) {
            throw ValidationException::withMessages(['activity' => 'That session is unavailable. Refresh and try again.']);
        }
        $session->ended_at = now();
        $session->end_reason = 'Revoked';
        $session->saveOrFail();
        PushDevice::where('user_id', $user->id)->where('activity_id', $id)->delete();
        // Laravel shares one remember token across browsers. Prevent silent re-entry.
        $user->setRememberToken(null);
    }

    public function change(Request $request, User $user, string $action): RedirectResponse
    {
        $data = $request->validate([
            'version' => 'required|integer|min:0',
            'comment' => 'required|string|max:1000',
            'activity' => $action === 'session-revoked' ? 'required|integer|min:1' : 'prohibited',
        ]);

        DB::transaction(function () use ($request, $user, $action, $data) {
            $users = User::whereKey([$request->user()->id, $user->id])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $actor = $users->get($request->user()->id);
            $account = $users->get($user->id);
            abort_unless($this->canManage($actor, $account), 403);
            $policy = str_starts_with($action, 'two-factor-');
            $require = $action === 'two-factor-required';
            if ($policy) {
                abort_unless($account->can('admin.access') && $account->hasVerifiedEmail(), 403);
            }
            if ((int) $data['version'] !== $account->moderation_version || ($policy && $account->staff_two_factor_required === $require)) {
                throw ValidationException::withMessages(['version' => 'Account security changed. Refresh and try again.']);
            }

            $event = AdminAuditEvent::begin($actor, $account, $action);
            $event->comment = $data['comment'];
            if ($action === 'session-revoked') {
                $this->revokeOne($account, (int) $data['activity']);
                $event->compare(['Session #'.$data['activity'] => 'Active'], ['Session #'.$data['activity'] => 'Revoked']);
            } else {
                if ($policy) {
                    $event->compare(['Staff 2FA' => $require ? 'Optional' : 'Required'], ['Staff 2FA' => $require ? 'Required' : 'Optional']);
                    $account->staff_two_factor_required = $require;
                }
                $account->moderation_version++;
                $account->setRememberToken(null);
            }
            $account->saveOrFail();
            $event->finish('completed');

            $message = match ($action) {
                'session-revoked' => 'An administrator signed out one of your devices.',
                'sessions-revoked' => 'An administrator signed you out on all devices.',
                'two-factor-required' => 'Two-factor authentication is now required for administration. Sign in again to check your setup.',
                'two-factor-optional' => 'Two-factor authentication is now optional for administration. Your existing setup remains enabled. Sign in again to review your settings.',
            };
            NoticeCenter::send($account, NoticeTopic::Security, AuditLog::actions()[$action], $message, 'security.edit');
        }, 3);

        return to_route('admin.users.security', $user)->with('notice', AuditLog::actions()[$action].'.');
    }
}
