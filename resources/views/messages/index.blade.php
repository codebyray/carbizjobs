<x-employer.layout title="Messages">
    <div class="em-heading">
        <div>
            <h1>Messages</h1>
            <x-portal.live-status />
            <p>Private questions and conversations with accepted connections.</p>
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
        @foreach (['inbox' => 'Inbox', 'unread' => 'Unread', 'questions' => 'Questions', 'archived' => 'Archived'] as $key => $label)
            <a href="{{ route('messages.index', $key === 'inbox' ? [] : ['folder' => $key]) }}" @if ($folder === $key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>
    @if ($folder === 'questions')
        <div class="mb-4 flex justify-end"><a class="em-link" href="{{ route('messages.questions.blocks') }}">Manage blocked questions →</a></div>
    @endif
    <div data-live-list="messages">
        @include('messages.list')
    </div>
</x-employer.layout>
