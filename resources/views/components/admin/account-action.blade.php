@props(['account', 'action', 'filters'])
@php
    $support = in_array($action, ['password-reset', 'verification']);
    $note = $action === 'note';
    $restrict = in_array($action, ['suspend', 'ban']);
    [$label, $icon, $description] = match ($action) {
        'password-reset' => ['Send password reset link', 'key', 'We’ll email a secure reset link to this address. The current password stays valid until the user changes it.'],
        'verification' => ['Resend verification email', 'envelope', 'We’ll send a new verification link to this address.'],
        'suspend' => ['Suspend account', 'pause-circle', 'Sign-in will be blocked and any public job listings hidden until access is restored.'],
        'ban' => ['Ban account', 'no-symbol', 'Sign-in will be blocked and any public job listings hidden indefinitely. Only an administrator can reverse a ban.'],
        'reinstate' => ['Reinstate account', 'check-circle', 'The user can sign in again. Eligible listings will return with their original expiration dates.'],
        'note' => ['Add note', 'pencil-square', 'Only staff with moderation access can read this note. It won’t be sent to the user.'],
    };
@endphp
<div x-data="{ busy: false }">
    <button type="button" id="account-{{ $action }}" aria-haspopup="dialog" aria-controls="confirm-{{ $action }}"
        @class(['em-btn', 'primary' => in_array($action, ['password-reset', 'reinstate']), 'danger' => $action === 'ban', 'suspend-action' => $action === 'suspend'])
        @click="$refs.dialog.showModal()">
        <flux:icon :icon="$icon" class="size-5"/> {{ $label }}
    </button>
    <dialog id="confirm-{{ $action }}" x-ref="dialog" class="account-dialog" aria-labelledby="title-{{ $action }}"
        aria-describedby="description-{{ $action }}" @cancel="if (busy) $event.preventDefault()">
        <form method="POST" action="{{ route($support ? 'admin.users.support' : 'admin.users.moderate', ['user' => $account, 'action' => $action] + $filters) }}"
            @submit="if (busy) { $event.preventDefault() } else { busy = true }">
            @csrf
            <header>
                <span @class(['user-avatar', 'restrict' => $restrict])><flux:icon :icon="$icon" class="size-6"/></span>
                <h2 id="title-{{ $action }}">{{ $label }}{{ $note ? '' : '?' }}</h2>
                <button type="button" aria-label="Close" @click="$refs.dialog.close()" :disabled="busy"><flux:icon.x-mark class="size-5"/></button>
            </header>
            <div class="dialog-content">
                <div class="dialog-account">
                    <strong>{{ $account->name }}</strong>
                    <p>{{ $account->email }}</p>
                </div>
                <p id="description-{{ $action }}">{{ $description }}</p>
                @if ($action === 'suspend')
                    <label>Suspension length
                        <select name="days" required>
                            @foreach (\App\Actions\ModerateAccount::DURATIONS as $days)
                                <option value="{{ $days }}" @selected($days === 7)>{{ $days ? $days.' '.Str::plural('day', $days) : 'Until manually reinstated' }}</option>
                            @endforeach
                        </select>
                    </label>
                @endif
                @unless ($support)
                    <input type="hidden" name="version" value="{{ $account->moderation_version }}">
                    <label>{{ $note ? 'Private note' : 'Reason for this change' }}
                        <textarea name="comment" rows="3" maxlength="1000" required @if (!$note) aria-describedby="reason-{{ $action }}" @endif></textarea>
                    </label>
                    @unless ($note)
                        <p class="dialog-help" id="reason-{{ $action }}">{{ $account->hasVerifiedEmail() ? 'This reason will be shared with the user by email and in their inbox.' : 'This address is unverified. The reason will only appear in moderation history.' }}</p>
                    @endunless
                @endunless
            </div>
            <footer>
                <button type="button" class="em-btn" autofocus @click="$refs.dialog.close()" :disabled="busy">Cancel</button>
                <button type="submit" @class(['em-btn primary', 'danger' => $action === 'ban', 'suspend-action' => $action === 'suspend']) :disabled="busy">
                    {{ $support ? 'Confirm and send' : ($note ? 'Save note' : $label) }}
                </button>
            </footer>
        </form>
    </dialog>
</div>
