@php
    $icons = [
        'invitations' => 'envelope', 'application' => 'inbox', 'contact' => 'user-plus', 'messages' => 'chat-bubble-left-right',
        'interviews' => 'calendar-days', 'feedback' => 'clipboard-document-check', 'decisions' => 'document-text',
        'tasks' => 'clipboard-document-check', 'evaluations' => 'chat-bubble-left-right', 'pipeline' => 'view-columns', 'team' => 'user-group', 'private' => 'lock-closed', 'shortlist' => 'bookmark',
    ];
@endphp
<section id="activity" class="em-card record-timeline" aria-labelledby="activity-heading">
    <h2 id="activity-heading"><flux:icon.clock/> Recruiting activity</h2>
    <div class="record-content">
        <p>
            @if ($saved)
                Your shortlist and company conversations. Open a position from the overview for its hiring history.
            @elseif ($owner)
                Activity for this job and your company conversation with the candidate. Private notes are visible only to you.
            @else
                Activity shared with you and your own private notes. Candidate messages and hiring decisions stay with the owner.
            @endif
        </p>
        <form class="em-fields" method="GET" action="{{ request()->url() }}#activity">
            <input type="hidden" name="tab" value="activity">
            <label>Activity type
                <select name="type">
                    @foreach ($types as $key => $label)
                        <option value="{{ $key }}" @selected($key === $type)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label>Sort by
                <select name="order">
                    <option value="newest" @selected($order === 'newest')>Newest first</option>
                    <option value="oldest" @selected($order === 'oldest')>Oldest first</option>
                </select>
            </label>
            <button type="submit" class="em-btn primary"><flux:icon.funnel class="size-4"/> Filter</button>
            @if ($type !== 'all' || $order !== 'newest' || !$events->onFirstPage())
                <a class="em-btn" href="{{ request()->url() }}?tab=activity#activity">Reset</a>
            @endif
        </form>
        @if ($events->isEmpty())
            <p class="py-4">No activity to show for this selection.</p>
        @else
            <ol aria-label="Recruiting events">
                @foreach ($events as $event)
                    <li>
                        <span class="event-icon"><flux:icon :icon="$icons[$event['type']]" class="size-4"/></span>
                        <div>
                            <strong>{{ $event['title'] }}</strong>
                            <p>{{ $event['context'] }}</p>
                            @if ($event['note'] !== null)
                                <div class="event-note whitespace-pre-wrap">{{ $event['note'] }}</div>
                            @endif
                            @if ($event['url'])
                                <a class="em-link" href="{{ $event['url'] }}">
                                    {{ $event['action'] }} <span aria-hidden="true">→</span>
                                </a>
                            @endif
                        </div>
                        <time datetime="{{ $event['at']->toIso8601String() }}">{{ $event['at']->format('M j, Y · g:i A T') }}</time>
                    </li>
                @endforeach
            </ol>
        @endif
        @if ($events->hasPages())
            <nav class="em-row" aria-label="Activity pages">
                @if ($events->previousPageUrl())<a class="em-btn compact" href="{{ $events->previousPageUrl() }}">← Previous</a>@endif
                <span>Page {{ $events->currentPage() }}</span>
                @if ($events->nextPageUrl())<a class="em-btn compact" href="{{ $events->nextPageUrl() }}">Next →</a>@endif
            </nav>
        @endif
    </div>
</section>
