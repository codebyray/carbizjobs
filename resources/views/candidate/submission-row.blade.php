<a class="submission-row" href="{{ route('candidate.submissions.show', $entry) }}">
    <div class="em-main">
        <strong>{{ $entry->job_title }}</strong>
        <p>{{ $entry->company_name }} · Applied {{ $entry->created_at->format('M j, Y') }}</p>
        @if (!$entry->withdrawn_at && !$entry->rejected_at && !$entry->hired_at && !$entry->invited_at && $entry->latestCommunication)
            <small class="em-link">{{ $entry->latestCommunication->status(candidate: true) }}</small>
        @endif
    </div>
    @include('candidate.submission-status', ['submission' => $entry])
    <flux:icon.chevron-right class="size-4"/>
</a>
