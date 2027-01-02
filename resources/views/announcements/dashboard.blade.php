@php($update = \App\Models\Announcement::visibleTo(auth()->user())->unreadFor(auth()->user())->prioritized()->first())
@if ($update)
    <aside class="announcement-box announcement-summary mb-5" data-severity="{{ $update->severity }}" aria-label="Unread announcement">
        <div class="min-w-0">
            <span class="announcement-kind"><flux:icon.megaphone class="size-4"/> {{ $update::SEVERITIES[$update->severity] }} · New announcement</span>
            <h2 class="my-1">{{ $update->title }}</h2>
            <p>{{ Str::limit($update->body, 160) }}</p>
        </div>
        <a class="em-btn compact" href="{{ route('announcements.index', ['unread' => 1]) }}">View announcements <flux:icon.arrow-right class="size-4"/></a>
    </aside>
@endif
