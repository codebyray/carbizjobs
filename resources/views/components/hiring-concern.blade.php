@props(['companyId', 'name', 'owner' => false, 'open' => false])
@php
    $title = $owner ? 'Dispute hiring ratings' : 'Report a concern';
    $reasons = $owner ? \App\Models\HiringReviewCase::DISPUTES : \App\Models\HiringReviewCase::REPORTS;
@endphp
<div x-data @if ($open) x-init="$nextTick(() => $refs.report.showModal())" @endif>
    <button type="button" class="em-btn compact" aria-haspopup="dialog" @click="$refs.report.showModal()">
        <flux:icon.flag class="size-4"/> {{ $title }}
    </button>
    <dialog class="account-dialog" aria-label="{{ $title }}" x-ref="report" @click.self="$el.close()">
        <form method="POST" action="{{ route('disputes.ratings.store', $companyId) }}">
            @csrf
            <header><h2>{{ $title }}</h2></header>
            <div class="dialog-content">
                <strong class="dialog-account">{{ $name }}</strong>
                <p>{{ $owner ? 'Explain what needs review. We cannot identify or contact individual reviewers for you.' : 'Report pressure, retaliation or a problem with hiring ratings. You do not need to leave a rating to report a concern.' }}</p>
                <label>Reason
                    <select required name="reason">
                        <option value="">Choose a reason</option>
                        @foreach ($reasons as $key => $label)
                            <option value="{{ $key }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label>What happened?
                    <textarea name="details" required minlength="20" maxlength="1500" rows="4" placeholder="Describe the issue in 20–1,500 characters."></textarea>
                </label>
                <p class="dialog-help">This private case is linked to your account so you can track it. Only the review team receives your statement. Leave out names, contact information and individual answers.</p>
            </div>
            <footer>
                <button type="button" class="em-btn" @click="$refs.report.close()">{{ $owner ? 'Close dispute' : 'Close report' }}</button>
                <button type="submit" class="em-btn primary">{{ $owner ? 'File dispute' : 'Send report' }}</button>
            </footer>
        </form>
    </dialog>
</div>
