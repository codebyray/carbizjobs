<nav class="board-wrap flex flex-wrap items-center justify-between gap-3 py-4" aria-label="Audience preview">
    <a class="board-button" href="{{ route('candidate.privacy.index') }}">← Privacy center</a>
    <strong>{{ $audience === 'visitor' ? 'Public visitor preview' : 'Approved employer preview' }}</strong>
    <a class="board-button" href="{{ route('candidate.profile.preview', ['audience' => $audience === 'visitor' ? 'employer' : 'visitor']) }}">
        {{ $audience === 'visitor' ? 'View as employer' : 'View as visitor' }}
    </a>
</nav>
