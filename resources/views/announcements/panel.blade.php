<div class="announcement-pane" data-page="{{ $page }}" data-unread="{{ (int) $unread }}" data-severity="{{ $selected?->severity }}">
    @if ($selected)
        <header>
            <button type="button" data-back><flux:icon.arrow-left class="size-4"/> Back to announcements</button>
            <h2>{{ $selected->title }}</h2>
            <p>Published {{ ($selected->starts_at ?? $selected->created_at)->format('M j, Y · H:i') }} UTC</p>
        </header>
        <article class="announcement-message">
            <p class="whitespace-pre-wrap">{{ $selected->body }}</p>
            @if ($selected->ends_at)
                <small>Ends {{ $selected->ends_at->format('M j, Y · H:i') }} UTC</small>
            @endif
        </article>
        <footer>
            <span class="announcement-kind" data-severity="{{ $selected->severity }}">{{ $selected::SEVERITIES[$selected->severity] }}</span>
            <button type="button" data-mark="{{ route('announcements.update', $selected) }}" data-selected="{{ $selected->id }}"
                data-revision="{{ $selected->revision }}" data-read="{{ $selected->is_read ? 0 : 1 }}">
                @unless ($selected->is_read)<flux:icon.check class="size-4"/>@endunless
                {{ $selected->is_read ? 'Mark unread' : 'Mark as read' }}
            </button>
        </footer>
    @else
        <div class="announcement-tools">
            <div role="group" aria-label="Filter announcements">
                <button type="button" data-filter="1" aria-pressed="{{ $unread ? 'true' : 'false' }}">Unread ({{ $count }})</button>
                <button type="button" data-filter="0" aria-pressed="{{ $unread ? 'false' : 'true' }}">All</button>
            </div>
            @if ($count)
                <button type="button" data-mark="{{ route('announcements.read-all') }}">Mark all read</button>
            @endif
        </div>
        <div class="announcement-results">
            @forelse ($posts as $post)
                <div class="announcement-item" data-severity="{{ $post->severity }}">
                    <button type="button" data-open="{{ $post->id }}">
                        <span class="announcement-kind">{{ $post::SEVERITIES[$post->severity] }}</span>
                        <strong>{{ $post->title }}</strong>
                        <span>{{ Str::limit(Str::squish($post->body), 105) }}</span>
                        <small>{{ ($post->starts_at ?? $post->created_at)->diffForHumans() }}</small>
                    </button>
                    @if ($post->is_read)
                        <small><flux:icon.check class="size-4"/> Read</small>
                    @else
                        <button type="button" data-mark="{{ route('announcements.update', $post) }}" data-revision="{{ $post->revision }}" data-read="1">Mark read</button>
                    @endif
                </div>
            @empty
                <div class="announcement-empty">
                    <flux:icon.check-circle class="size-10"/>
                    <h3>{{ $unread ? 'You’re all caught up' : 'No current announcements' }}</h3>
                    <p>{{ $unread ? 'There are no unread announcements.' : 'New updates will appear here.' }}</p>
                </div>
            @endforelse
            @if ($posts->hasPages())
                <nav aria-label="Announcement pages">
                    @if ($page > 1)<button type="button" data-go="{{ $page - 1 }}">Previous</button>@endif
                    <span>Page {{ $page }}</span>
                    @if ($posts->hasMorePages())<button type="button" data-go="{{ $page + 1 }}">Next</button>@endif
                </nav>
            @endif
        </div>
    @endif
</div>
