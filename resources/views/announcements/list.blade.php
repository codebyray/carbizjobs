<nav class="em-tabs" aria-label="Filter announcements">
    <a href="{{ route('announcements.index') }}" @if (!$unread) aria-current="page" @endif>All</a>
    <a href="{{ route('announcements.index', ['unread' => 1]) }}" @if ($unread) aria-current="page" @endif>Unread</a>
</nav>
@forelse ($announcements as $post)
    <article class="announcement-box em-card mb-4" data-severity="{{ $post->severity }}">
        <div class="em-row">
            <span class="announcement-kind"><flux:icon.megaphone class="size-4"/> {{ $post::SEVERITIES[$post->severity] }}</span>
            @unless ($post->is_read)<span class="em-badge draft">Unread</span>@endunless
            <small class="ms-auto">{{ ($post->starts_at ?? $post->created_at)->format('M j, Y') }}</small>
        </div>
        <h2 class="my-2">{{ $post->title }}</h2>
        <p class="whitespace-pre-wrap">{{ $post->body }}</p>
        <div class="em-row mt-4">
            @if ($post->ends_at)<small>Ends {{ $post->ends_at->format('M j, Y · H:i') }} UTC</small>@endif
            <form class="ms-auto" method="POST" action="{{ route('announcements.update', $post) }}">
                @csrf @method('PATCH')
                <input type="hidden" name="revision" value="{{ $post->revision }}">
                <input type="hidden" name="unread" value="{{ (int) $unread }}">
                <button class="em-btn compact {{ $post->is_read ? '' : 'primary' }}" name="read" value="{{ $post->is_read ? 0 : 1 }}">
                    @unless ($post->is_read)<flux:icon.check class="size-4"/>@endunless
                    {{ $post->is_read ? 'Mark unread' : 'Mark as read' }}
                </button>
            </form>
        </div>
    </article>
@empty
    <div class="em-card em-empty">
        <flux:icon.megaphone class="size-8"/>
        <h2>{{ $unread ? 'You’re all caught up' : 'No current announcements' }}</h2>
        @if ($unread)<a class="em-link" href="{{ route('announcements.index') }}">View all announcements →</a>@endif
    </div>
@endforelse
{{ $announcements->links() }}
