<?php

namespace App\Http\Controllers\Admin;

use App\Models\AdminAuditEvent;
use App\Models\EarlyAccessInvitation;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Notifications\EarlyAccessInvite;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class InvitationController
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => 'nullable|string|max:255',
            'status' => ['nullable', 'string', Rule::in(EarlyAccessInvitation::STATUSES)],
            'role' => ['nullable', 'string', Rule::in(EarlyAccessInvitation::ROLES)],
        ]);
        $query = EarlyAccessInvitation::query();
        if ($role = $filters['role'] ?? null) {
            $query->where('role', $role);
        }
        if ($status = $filters['status'] ?? null) {
            $query->inStatus($status);
        }
        if ($term = $filters['q'] ?? null) {
            if (preg_match('/^#([0-9]{1,18})$/D', $term, $match)) {
                $query->whereKey($match[1]);
            } else {
                $query->whereRaw("email LIKE ? ESCAPE '!'", ['%'.strtr(Str::lower($term), ['!' => '!!', '%' => '!%', '_' => '!_']).'%']);
            }
        }

        return view('admin.early-access', [
            'filters' => $filters, 'roles' => EarlyAccessInvitation::ROLES, 'statuses' => EarlyAccessInvitation::STATUSES,
            'invitations' => $query->orderByRaw("case when status = 'pending' then 0 else 1 end")->latest('id')->paginate(20)->withQueryString(),
            'pending' => EarlyAccessInvitation::inStatus('pending')->count(),
            'active' => EarlyAccessInvitation::inStatus('invited')->count(),
            'expired' => EarlyAccessInvitation::inStatus('expired')->count(),
            'registrations' => EarlyAccessInvitation::sum('uses'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'type' => 'required|string|in:email,link',
            'role' => ['required', 'string', Rule::in(EarlyAccessInvitation::ROLES)],
            'email' => 'exclude_unless:type,email|required|string|email|max:255',
            'days' => 'required|integer|between:1,30',
            'max_uses' => 'exclude_unless:type,link|required|integer|between:1,100',
        ]);

        $link = DB::transaction(function () use ($request, $data) {
            $email = isset($data['email']) ? Str::lower($data['email']) : null;
            $invitation = new EarlyAccessInvitation(['role' => $data['role'], 'email' => $email]);
            if ($email) {
                $invitation = EarlyAccessInvitation::firstOrCreate($invitation->getAttributes());
                if (! $invitation->wasRecentlyCreated) {
                    throw ValidationException::withMessages(['email' => 'An entry already exists for this email and role. Use the list below to manage it.']);
                }
            }

            $token = $this->issue($invitation, $data['days'], $data['max_uses'] ?? 1);
            AdminAuditEvent::begin($request->user(), $invitation, $email ? 'invite-send' : 'invite-link')->finish('completed');

            return $email ? null : route('invitations.open', $token);
        });

        return to_route('admin.early-access.index')->with($link
            ? ['invitation_link' => $link, 'notice' => 'Group link created. Copy it now.']
            : ['notice' => 'Invitation queued for delivery.']);
    }

    public function update(Request $request, EarlyAccessInvitation $invitation, string $action): RedirectResponse
    {
        $data = $request->validate(['days' => 'sometimes|integer|between:1,30']);

        $message = DB::transaction(function () use ($request, $invitation, $action, $data) {
            $record = EarlyAccessInvitation::lockForUpdate()->findOrFail($invitation->id);
            $before = $record->state();
            $allowed = match ($action) {
                'approve', 'decline' => $before === 'pending',
                'resend' => $record->email && in_array($before, ['invited', 'expired', 'revoked', 'declined'], true),
                'revoke' => $before === 'invited',
            };
            if (! $allowed) {
                throw ValidationException::withMessages(['invitation' => 'This action is unavailable. Refresh the list and try again.']);
            }

            if ($action === 'approve' || $action === 'resend') {
                $this->issue($record, $data['days'] ?? 7);
                $message = 'Invitation queued for delivery.';
            } else {
                $record->close($action === 'decline' ? 'declined' : 'revoked');
                $message = $action === 'decline' ? 'Waitlist request declined.' : 'Invitation revoked.';
            }
            $event = AdminAuditEvent::begin($request->user(), $record, 'invite-'.$action);
            $event->previous_status = $before;
            $event->new_status = $record->status;
            $event->finish('completed');

            return $message;
        });

        return back()->with('notice', $message);
    }

    private function issue(EarlyAccessInvitation $invitation, int $days, int $limit = 1): string
    {
        if (PlatformSetting::registrationMode($invitation->role) === 'paused') {
            throw ValidationException::withMessages(['role' => 'Registration is paused for this account type.']);
        }
        if ($invitation->email && User::where('email', $invitation->email)->exists()) {
            throw ValidationException::withMessages(['email' => 'This email already has an account.']);
        }

        $token = $invitation->issue($days, $limit);
        if ($invitation->email) {
            Notification::route('mail', $invitation->email)->notify(new EarlyAccessInvite($invitation, $token));
        }

        return $token;
    }
}
