<x-employer.layout title="Submitted applications">
    <div class="em-heading">
        <div>
            <h1>Submitted applications</h1>
            <p>Open an application to see its timeline and next steps. Organize all your jobs in your <a class="em-link" href="{{ route('candidate.applications.board') }}">job workspace</a>. For applications without a job listing, visit <a class="em-link" href="{{ route('candidate.general.index') }}">General applications</a>.</p>
        </div>
        <a class="em-btn primary" href="{{ route('jobs.index') }}"><flux:icon.magnifying-glass class="size-4"/> Find jobs</a>
    </div>
    <section class="em-card submission-panel" aria-label="Application history">
        @forelse ($submissions as $entry)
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
        @empty
            <div class="em-empty">
                <flux:icon.paper-airplane class="size-7"/>
                <h2>No applications yet</h2>
                <p>Choose “Quick Apply” on a listing to send your first application.</p>
            </div>
        @endforelse
    </section>
    {{ $submissions->links() }}
</x-employer.layout>
