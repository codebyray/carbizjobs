<x-employer.layout title="Messages">
    <div class="em-heading">
        <div>
            <h1>Messages</h1>
            <p>Private conversations with your accepted connections.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a class="em-btn" href="{{ route('messages.reports.index') }}"><flux:icon.flag class="size-4"/> My reports</a>
            @can('employer-portal')
                <a class="em-btn" href="{{ route('employer.contacts.index') }}"><flux:icon.paper-airplane class="size-4"/> Sent requests</a>
            @endcan
            @if ($viewer->can(['candidate-portal', 'profile.own.view']))
                <a class="em-btn" href="{{ route('candidate.contacts.index') }}"><flux:icon.inbox class="size-4"/> Contact requests</a>
            @endif
        </div>
    </div>
    @include('messages.pause', ['until' => $viewer->messagingPauseUntil()])
    <nav class="em-tabs" aria-label="Message folders">
        @foreach (['inbox' => 'Inbox', 'unread' => 'Unread', 'archived' => 'Archived'] as $key => $label)
            <a href="{{ route('messages.index', $key === 'inbox' ? [] : ['folder' => $key]) }}" @if ($folder === $key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>
    @if ($threads->isEmpty())
        <div class="em-card em-empty">
            <flux:icon.chat-bubble-left-right class="size-7"/>
            @if ($folder === 'inbox')
                <h2>No conversations yet</h2>
                <p>Once a candidate accepts an employer’s request, either person can start the conversation here.</p>
            @else
                <h2>{{ $folder === 'unread' ? 'You’re all caught up' : 'No archived conversations' }}</h2>
                <a class="em-link" href="{{ route('messages.index') }}">Return to inbox →</a>
            @endif
        </div>
    @else
        <section class="em-card pm-list" aria-label="Conversations">
            @foreach ($threads as $thread)
                @php
                    $employer = $thread->sender_id === $viewer->id;
                    $last = $thread->latestMessage;
                @endphp
                <a class="pm-preview" href="{{ route('messages.show', $thread->id) }}">
                    @include('messages.avatar')
                    <div class="min-w-0">
                        <div class="flex items-center gap-2">
                            <strong class="truncate">{{ $employer ? $thread->profile->display_name : $thread->company->name }}</strong>
                            @if ($thread->unread_count)
                                <span class="pm-unread">{{ $thread->unread_count }}<span class="sr-only"> unread messages</span></span>
                            @endif
                        </div>
                        @if ($employer)<small class="block truncate">{{ $thread->company->name }}</small>@endif
                        <p class="truncate">{{ $last ? ($last->sender_id === $viewer->id ? 'You · ' : '').$last->body : 'Request accepted · Send the first message' }}</p>
                    </div>
                    <time datetime="{{ $thread->updated_at->toAtomString() }}">{{ $thread->updated_at->isCurrentMinute() ? 'Just now' : $thread->updated_at->diffForHumans(short: true) }}</time>
                    <flux:icon.chevron-right class="size-4"/>
                </a>
            @endforeach
        </section>
        {{ $threads->links() }}
    @endif
</x-employer.layout>
