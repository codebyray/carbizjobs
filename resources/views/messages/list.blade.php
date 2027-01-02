@if ($threads->isEmpty())
    <div class="em-card em-empty">
        <flux:icon.chat-bubble-left-right class="size-7"/>
        @if ($folder === 'inbox')
            <h2>No conversations yet</h2>
            <p>Private questions and accepted contact requests will appear here.</p>
        @elseif ($folder === 'questions')
            <h2>No questions yet</h2>
            <p>Candidates can start a private conversation from a job listing or company page.</p>
        @else
            <h2>{{ $folder === 'unread' ? 'You’re all caught up' : 'No archived conversations' }}</h2>
            <a class="em-link" href="{{ route('messages.index') }}">Return to inbox →</a>
        @endif
    </div>
@else
    <section class="em-card pm-list" aria-label="Conversations">
        @foreach ($threads as $thread)
            @php
                $question = $thread instanceof \App\Models\EmployerQuestion;
                $employer = $thread->isEmployer($viewer);
                $last = $thread->latestMessage;
            @endphp
            <a class="pm-preview" href="{{ route($question ? 'messages.questions.show' : 'messages.show', $thread->id) }}">
                @include('messages.avatar')
                <div class="min-w-0">
                    <div class="flex items-center gap-2">
                        <strong class="truncate">{{ $employer ? ($question ? $thread->candidateLabel() : $thread->profile->display_name) : $thread->company->name }}</strong>
                        @if ($thread->unread_count)
                            <span class="pm-unread">{{ $thread->unread_count }}<span class="sr-only"> unread messages</span></span>
                        @endif
                    </div>
                    @if ($question)
                        @if ($employer || $thread->job?->employer_id === $thread->employer_id)
                            <small class="block truncate">
                                @if ($employer){{ $thread->company->name }}@endif
                                @if ($thread->job?->employer_id === $thread->employer_id){{ $employer ? ' · ' : '' }}{{ $thread->job->title }}@endif
                            </small>
                        @endif
                        <div class="mt-1 flex flex-wrap items-center gap-2 text-sm">
                            <span class="em-badge {{ $thread->answered_at ? 'active' : 'pending' }}">{{ $thread->statusLabel() }}</span>
                            {{ $thread->label() }}
                        </div>
                    @elseif ($employer)
                        <small class="block truncate">{{ $thread->company->name }}</small>
                    @elseif ($thread->company->ownerIdentity || $thread->recruiter)
                        <small class="block truncate">{{ $thread->company->ownerIdentity?->name ?? 'Company owner' }}@if ($thread->recruiter) · Recruiting contact · {{ $thread->recruiter->name }}@endif</small>
                    @endif
                    <p class="truncate">{{ $last ? ($last->sender_id === $viewer->id ? 'You · ' : '').$last->body : 'Request accepted · Send the first message' }}</p>
                </div>
                <time datetime="{{ $thread->updated_at->toAtomString() }}">{{ $thread->updated_at->isCurrentMinute() ? 'Just now' : $thread->updated_at->diffForHumans(short: true) }}</time>
                <flux:icon.chevron-right class="size-4"/>
            </a>
        @endforeach
    </section>
    {{ $threads->links() }}
@endif
