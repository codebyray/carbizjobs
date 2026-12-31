@php use App\Models\CertificationReview; @endphp
<header>
    <h2 id="certificate-history-title">{{ $item->label() }} · Review history</h2>
    <button type="button" aria-label="Close" data-cancel><flux:icon.x-mark class="size-5"/></button>
</header>
<div class="dialog-content">
    <p>Decisions apply only to the details and document submitted at that time.</p>
    @foreach ($history as $entry)
        <section class="dialog-account space-y-2 wrap-anywhere">
            <strong>{{ CertificationReview::TYPES[$entry->request_type] }} #{{ $entry->id }} · {{ $entry->status === 'pending' && $item->expired() ? 'Expired before review' : CertificationReview::STATUSES[$entry->status] }}</strong>
            <p>Submitted {{ $entry->consented_at->format('M j, Y') }} @if ($entry->previous_review_id) · Follows #{{ $entry->previous_review_id }} @endif</p>
            @if ($entry->appeal_reason)<p class="whitespace-pre-line"><strong>Your appeal</strong><br>{{ $entry->appeal_reason }}</p>@endif
            @if ($entry->reviewed_at)<p>Reviewed {{ $entry->reviewed_at->format('M j, Y') }}</p>@endif
            @if ($entry->feedback)<p class="whitespace-pre-line"><strong>Reviewer feedback</strong><br>{{ $entry->feedback }}</p>@endif
            @if ($entry->superseded_at)<p>Certification changed {{ $entry->superseded_at->format('M j, Y') }}</p>@endif
        </section>
    @endforeach
</div>
<footer><button type="button" class="em-btn" data-cancel>Close</button></footer>
