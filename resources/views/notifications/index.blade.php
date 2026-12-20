<x-employer.layout title="Notifications">
    <div class="em-editor">
        <div class="em-heading">
            <h1>Notifications</h1>
            <a class="em-btn" href="{{ route('notifications.preferences') }}"><flux:icon.adjustments-horizontal class="size-4"/> Preferences</a>
        </div>
        <nav class="em-tabs" aria-label="Filter notifications">
            <a href="{{ route('notifications.index') }}" @if (!$unread) aria-current="page" @endif>All</a>
            <a href="{{ route('notifications.index', ['unread'=>1]) }}" @if ($unread) aria-current="page" @endif>Unread</a>
            @if (auth()->user()->inbox()->whereNull('read_at')->exists())
                <form method="POST" action="{{ route('notifications.read-all') }}" class="ms-auto self-center">
                    @csrf
                    <button class="em-link text-sm">Mark all as read</button>
                </form>
            @endif
        </nav>
        <section class="em-card em-list" aria-label="Notifications">
            @forelse ($notices as $notice)
                <article class="listing-line">
                    <div class="em-main">
                        <div class="em-row">
                            @if (!$notice->read_at)<span class="em-badge active">Unread</span>@endif
                            <small>{{ $notice->created_at->diffForHumans() }}</small>
                        </div>
                        <form method="POST" action="{{ route('notifications.open', $notice->id) }}">
                            @csrf
                            <button class="em-link mt-1 text-start"><strong>{{ $notice->data['title'] }}</strong></button>
                        </form>
                        <p>{{ $notice->data['message'] }}</p>
                    </div>
                    <form method="POST" action="{{ route('notifications.status',$notice->id) }}">
                        @csrf @method('PATCH')
                        <button class="em-link text-sm" name="read" value="{{ $notice->read_at ? 0 : 1 }}">{{ $notice->read_at ? 'Mark unread' : 'Mark read' }}</button>
                    </form>
                </article>
            @empty
                <div class="em-empty">
                    <flux:icon.bell class="size-8"/>
                    <h2>{{ $unread ? 'You’re all caught up' : 'No notifications yet' }}</h2>
                    <p>{{ $unread ? 'There are no unread updates.' : 'Your account updates will appear here.' }}</p>
                    <a class="em-link" href="{{ $unread ? route('notifications.index') : route('notifications.preferences') }}">{{ $unread ? 'View all notifications' : 'Choose what you receive' }} →</a>
                </div>
            @endforelse
        </section>
        {{ $notices->links() }}
    </div>
</x-employer.layout>
