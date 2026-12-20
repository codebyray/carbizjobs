<header>
    <span class="user-avatar"><flux:icon.flag class="size-5"/></span>
    <h2 id="review-title">Message report #{{ $case->id }}</h2>
    <button type="button" aria-label="Close" data-cancel><flux:icon.x-mark class="size-5"/></button>
</header>
<div class="dialog-content">
    <div class="em-row">
        <strong>{{ \App\Models\MessageReport::REASONS[$case->reason] }}</strong>
        <span class="em-badge {{ $case->reviewed_at ? 'draft' : 'pending' }}">{{ $case->statusLabel() }}</span>
    </div>
    <div>
        @if ($case->sender)
            @can('users.view')
                <a class="em-link" href="{{ route('admin.users.show', $case->sender_id) }}">{{ $case->sender->name }} · Sender #{{ $case->sender_id }} →</a>
            @else
                <strong>Sender #{{ $case->sender_id }}</strong>
            @endcan
        @else
            <strong>Sender account deleted</strong>
        @endif
        <p>Sent {{ $case->sent_at->format('M j, Y · H:i T') }}</p>
    </div>
    <blockquote class="pm-evidence">{{ $case->evidence }}</blockquote>
    <div>
        <strong>Recipient’s explanation</strong>
        <p class="whitespace-pre-line">{{ $case->details ?? 'No additional details.' }}</p>
    </div>
    @if ($case->reviewed_at)
        <div>
            <strong>{{ $case->reviewer?->name ?? 'Former reviewer' }} · {{ $case->reviewed_at->format('M j, Y · H:i T') }}</strong>
            <p class="whitespace-pre-line">{{ $case->review_note }}</p>
        </div>
        @if ($case->lifted_at)
            <div>
                <strong>Restored by {{ $case->liftedBy?->name ?? 'Former reviewer' }} · {{ $case->lifted_at->format('M j, Y · H:i T') }}</strong>
                <p class="whitespace-pre-line">{{ $case->lift_note }}</p>
            </div>
        @elseif ($case->restricted_until && !$case->pausedNow())
            <p>Sending pause ended {{ $case->restricted_until->format('M j, Y · H:i T') }}.</p>
        @endif
    @endif
    @if ($paused)
        <strong>Sending paused until {{ $paused->format('M j, Y · H:i T') }}</strong>
    @endif
</div>
@if (!$case->reviewed_at || ($case->pausedNow() && $canRestrict))
    <form method="post" action="{{ route('admin.message-reports.resolve', $case) }}" data-confirm="Review your decision for report #{{ $case->id }}.">
        @csrf @method('PATCH')
        <div class="dialog-content">
            <label>Internal decision note
                <textarea name="note" rows="2" required minlength="5" maxlength="1000" placeholder="Explain your decision for other reviewers"></textarea>
            </label>
            @if (!$case->reviewed_at)
                <p>Confirming closes only the reported conversation. Dismissing leaves it unchanged. The recipient will receive the outcome.</p>
                @if ($canRestrict && !$paused)
                    <p>Pausing also stops this account from sending messages or contact requests for {{ config('recruiting.sending_pause_days') }} days.</p>
                @endif
            @endif
        </div>
        <footer>
            @if ($case->reviewed_at)
                <button class="em-btn primary" name="action" value="restore" data-decision="Allow sending again for this account. Closed conversations stay closed.">Restore sending</button>
            @else
                <button class="em-btn" name="action" value="dismiss" data-decision="Leave the conversation unchanged and notify the recipient of the decision.">Dismiss</button>
                <button class="em-btn primary" name="action" value="confirm" data-decision="Confirm the violation and close this conversation for both participants.">Confirm &amp; close</button>
                @if ($canRestrict && !$paused)
                    <button class="em-btn danger" name="action" value="pause" data-decision="Confirm the violation, close this conversation and pause sending across the account for {{ config('recruiting.sending_pause_days') }} days.">Confirm &amp; pause sending</button>
                @endif
            @endif
        </footer>
    </form>
@endif
