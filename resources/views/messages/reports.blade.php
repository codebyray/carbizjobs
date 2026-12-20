<x-employer.layout title="My reports">
    <a class="em-link" href="{{ route('messages.index') }}">← Messages</a>
    <div class="em-heading">
        <div><h1>My reports</h1><p>Track messages you’ve reported, including reports from closed conversations.</p></div>
        <a class="em-btn" href="{{ route('support.create') }}"><flux:icon.lifebuoy class="size-4"/> Contact support</a>
    </div>
    @forelse ($reports as $report)
        <article class="em-card pm-review-row">
            <div>
                <small>Report #{{ $report->id }} · Filed {{ $report->created_at->format('M j, Y') }}</small>
                <h2>{{ \App\Models\MessageReport::REASONS[$report->reason] }}</h2>
                <p>Message received {{ $report->sent_at->format('M j, Y · H:i T') }}</p>
                @if ($report->reviewed_at)
                    <p>Reviewed {{ $report->reviewed_at->format('M j, Y') }} · {{ $report->resolution === 'confirmed' ? 'We confirmed a violation and closed the conversation.' : 'We could not confirm a violation.' }}</p>
                @endif
            </div>
            <span class="em-badge {{ $report->reviewed_at ? 'active' : 'pending' }}">{{ $report->reviewed_at ? 'Reviewed' : 'Awaiting review' }}</span>
        </article>
    @empty
        <div class="em-card em-empty"><flux:icon.flag class="size-7"/><h2>No reports yet</h2><p>Choose Report under a message you received to send it for review.</p></div>
    @endforelse
    {{ $reports->links() }}
</x-employer.layout>
