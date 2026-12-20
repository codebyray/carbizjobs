<dialog id="message-report" class="account-dialog" aria-labelledby="message-report-title">
    <form method="post" data-history="{{ route('messages.reports.index') }}">
        @csrf
        <header>
            <span class="user-avatar"><flux:icon.flag class="size-5"/></span>
            <h2 id="message-report-title">Report message</h2>
            <button type="button" aria-label="Close" data-cancel><flux:icon.x-mark class="size-5"/></button>
        </header>
        <div class="dialog-content">
            <p>We keep a copy of this message and your explanation for review, even if the original is deleted. The rest of the conversation stays private.</p>
            <blockquote class="pm-evidence" data-excerpt></blockquote>
            <label>Reason
                <select name="reason" required>
                    <option value="">Choose a reason</option>
                    @foreach (\App\Models\MessageReport::REASONS as $key => $reason)
                        <option value="{{ $key }}">{{ $reason }}</option>
                    @endforeach
                </select>
            </label>
            <label>What happened?
                <textarea name="details" maxlength="1000" rows="3" placeholder="Optional unless you choose Other concern"></textarea>
            </label>
            <p class="dialog-help">The sender won’t be notified that you filed a report. You can still end the conversation afterward.</p>
            <div role="alert" hidden></div>
        </div>
        <footer>
            <button type="button" class="em-btn" data-cancel>Cancel</button>
            <button type="submit" class="em-btn primary"><flux:icon.flag class="size-4"/> Send report</button>
        </footer>
    </form>
</dialog>
