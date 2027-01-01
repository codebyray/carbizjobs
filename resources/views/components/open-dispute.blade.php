@props(['action', 'version' => null, 'existing' => null])
@if ($existing)
    <a class="em-link" href="{{ route('disputes.index', ['case' => $existing]) }}">{{ $version ? 'View appeal' : 'View dispute' }} →</a>
@else
    <details class="rounded-lg bg-[var(--soft)] p-4">
        <summary class="cursor-pointer font-semibold">{{ $version ? 'Appeal decision' : 'Dispute endorsement' }}</summary>
        <form class="mt-3 grid gap-3" method="POST" action="{{ $action }}" data-confirm="Send this statement to the review team? You can track their response under My disputes &amp; appeals.">
            @csrf
            @if ($version)<input type="hidden" name="version" value="{{ $version }}">@endif
            <p>{{ $version ? 'Explain why the decision should change. The current restrictions stay in place during review.' : 'Explain what is inaccurate or unauthorized. The endorsement stays unchanged during review.' }}</p>
            <label>Private statement
                <textarea name="message" required rows="3" minlength="15" maxlength="2000" placeholder="Use at least 15 characters. Leave out sensitive information."></textarea>
            </label>
            <button class="em-btn primary justify-self-start"><flux:icon.scale class="size-4"/> {{ $version ? 'Submit appeal' : 'Submit dispute' }}</button>
        </form>
    </details>
@endif
