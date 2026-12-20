@props(['account', 'action', 'activity' => null, 'personal' => false])
@php
    $key = $action.'-'.$activity?->id;
    [$label, $icon, $description] = match ($action) {
        'session-revoked' => ['Revoke session', 'no-symbol', 'This device will be signed out on its next request. Other active sessions will stay open. Remembered sign-ins will be cleared on all devices.'],
        'sessions-revoked' => ['Sign out all devices', 'arrow-right-start-on-rectangle', 'All sessions and remembered sign-ins will end, including any devices that haven’t appeared here yet. The user can sign in again.'],
        'two-factor-required' => ['Require 2FA', 'shield-check', 'All devices will be signed out. This user must set up and verify two-factor authentication before accessing administration.'],
        'two-factor-optional' => ['Make 2FA optional', 'shield-exclamation', 'All devices will be signed out. The user can turn off two-factor authentication in settings. Their current setup will stay in place.'],
    };
@endphp
<div x-data="{ busy: false }">
    <button type="button" @class(['em-btn', 'danger' => $action !== 'two-factor-required', 'primary' => $action === 'two-factor-required'])
        aria-haspopup="dialog" aria-controls="{{ $key }}" @click="$refs.dialog.showModal()">
        <flux:icon :icon="$icon" class="size-4"/> {{ $label }}
    </button>
    <dialog id="{{ $key }}" x-ref="dialog" class="account-dialog" aria-labelledby="{{ $key }}-title" aria-describedby="{{ $key }}-details"
        @cancel="if (busy) $event.preventDefault()">
        <form method="POST" action="{{ $personal ? route('security.revoke') : route('admin.users.security.change', [$account, $action]) }}"
            @submit="if (busy) { $event.preventDefault() } else { busy = true }">
            @csrf
            <header>
                <span class="user-avatar"><flux:icon :icon="$icon" class="size-5"/></span>
                <h2 id="{{ $key }}-title">{{ $label }}?</h2>
                <button type="button" aria-label="Close" @click="$refs.dialog.close()" :disabled="busy"><flux:icon.x-mark class="size-5"/></button>
            </header>
            <div class="dialog-content">
                <div class="dialog-account">
                    <strong>{{ $account->name }}</strong>
                    <p>{{ $account->email }}</p>
                    @if ($activity)
                        <input type="hidden" name="activity" value="{{ $activity->id }}">
                        <p>{{ $activity->device }} · {{ $activity->ip }} · {{ $activity->created_at->format('M j, H:i T') }}</p>
                    @endif
                </div>
                <p id="{{ $key }}-details">{{ $description }}</p>
                @unless ($personal)
                    <input type="hidden" name="version" value="{{ $account->moderation_version }}">
                    <label>Reason for the audit log
                        <textarea name="comment" rows="3" maxlength="1000" required></textarea>
                    </label>
                    <p class="dialog-help">The reason stays private. Verified users receive a security alert about the change.</p>
                @endunless
            </div>
            <footer>
                <button class="em-btn" type="button" autofocus @click="$refs.dialog.close()" :disabled="busy">Cancel</button>
                <button type="submit" @class(['em-btn primary', 'restrict' => $action !== 'two-factor-required']) :disabled="busy">{{ $label }}</button>
            </footer>
        </form>
    </dialog>
</div>
