<header>
    <h2 id="review-title">Review history · #{{ $case->id }}</h2>
    <button type="button" aria-label="Close" data-cancel><flux:icon.x-mark class="size-5"/></button>
</header>
<div class="dialog-content">
    <p>Requests for this certification, newest first. Documents are available only while a request is pending.</p>
    @foreach ($history as $entry)
        <section class="dialog-account space-y-2">
            <strong>#{{ $entry->id }} · {{ \App\Models\CertificationReview::STATUSES[$entry->status] }}</strong>
            <p>{{ \App\Models\CertificationReview::TYPES[$entry->request_type] }} @if ($entry->previous_review_id) · Follows #{{ $entry->previous_review_id }} @endif</p>
            @if ($entry->appeal_reason)<p class="whitespace-pre-line wrap-anywhere"><strong>Candidate appeal</strong><br>{{ $entry->appeal_reason }}</p>@endif
            <p>Submitted {{ $entry->consented_at->format('M j, Y · H:i T') }} · Revision {{ $entry->submitted_revision }}</p>
            @if ($entry->reviewed_at)
                <p>{{ $entry->reviewer?->name ?? 'Former reviewer' }} · {{ $entry->reviewed_at->format('M j, Y · H:i T') }}</p>
                @if ($entry->feedback)<p class="whitespace-pre-line"><strong>Candidate message</strong><br>{{ $entry->feedback }}</p>@endif
                @if ($entry->internal_note)<p class="whitespace-pre-line"><strong>Internal note</strong><br>{{ $entry->internal_note }}</p>@endif
                @if ($entry->superseded_at)<p>Credential changed {{ $entry->superseded_at->format('M j, Y · H:i T') }}</p>@endif
            @elseif ($entry->status !== 'pending')
                <p>Closed {{ $entry->updated_at->format('M j, Y · H:i T') }}</p>
            @endif
        </section>
    @endforeach
</div>
<footer><button type="button" class="em-btn" data-cancel>Close</button></footer>
