@php
    use App\Models\SupportTicket;
    $prefix = $staff ? 'admin.support.' : 'support.';
    $feedback = $staff && $queue === 'feedback';
    $title = $feedback ? 'Feedback & ideas' : ($staff ? 'Support queue' : 'My requests');
@endphp
<x-employer.layout :title="$title">
    <div class="em-heading">
        <div>
            <h1>{{ $title }}</h1>
            <p>{{ $feedback ? 'Review feedback, investigate bugs and group suggestions for the public board.' : ($staff ? 'Triage incoming requests, assign work and track response deadlines.' : 'Read replies, share files and follow the progress of your support requests.') }}</p>
        </div>
        @if ($feedback)
            <a class="em-btn primary" href="{{ route('admin.support.features') }}"><flux:icon.light-bulb class="size-4"/> Manage feature board</a>
        @elseif ($staff)
            <a class="em-btn" href="{{ route('admin.support.index', ['queue' => 'safety']) }}"><flux:icon.shield-check class="size-4"/> Trust &amp; Safety</a>
        @endif
        @unless ($staff)
            <a class="em-btn primary" href="{{ route('support.create') }}"><flux:icon.plus class="size-4"/> New request</a>
        @endunless
    </div>
    @if ($staff)
        @include('support.tabs')
        <div class="portal-metrics">
            @if ($feedback)
                <x-portal.metric icon="inbox" label="All feedback" :value="$counts->sum()" :href="route('admin.support.index', ['queue' => 'feedback'])"/>
                @foreach (['bug' => ['Bug reports', 'wrench-screwdriver', 'amber'], 'idea' => ['Feature requests', 'light-bulb', 'purple'], 'feedback' => ['General feedback', 'chat-bubble-left-ellipsis', 'green']] as $kind => [$label, $icon, $tone])
                    <x-portal.metric :icon="$icon" :label="$label" :tone="$tone" :value="$counts->get($kind, 0)" :href="route('admin.support.index', ['queue' => 'feedback', 'kind' => $kind])"/>
                @endforeach
            @else
                @foreach (['active' => ['Needs a reply', 'inbox', 'blue'], 'unassigned' => ['Unassigned', 'users', 'purple'], 'mine' => ['Assigned to me', 'user-circle', 'green'], 'overdue' => ['Overdue', 'clock', 'amber']] as $key => [$label, $icon, $tone])
                    <x-portal.metric :icon="$icon" :label="$label" :tone="$tone" :value="$counts[$key]" :href="route('admin.support.index', ['queue' => $key])"/>
                @endforeach
            @endif
        </div>
    @endif
    <section class="portal-section support-directory" @if ($staff) x-data="{ selected: [], assignee: '', priority: '' }" @endif>
        <header class="portal-section-title">
            <h2><flux:icon.chat-bubble-left-right class="size-5"/> {{ match ($queue) {
                'feedback' => 'Feedback tickets', 'safety' => 'Trust & Safety', 'active' => 'Needs a reply', 'mine' => 'Assigned to me', 'unassigned' => 'Unassigned', 'overdue' => 'Overdue', default => 'All requests'
            } }}</h2>
            <span class="platform-context">{{ $tickets->total() }} {{ Str::plural('request', $tickets->total()) }}</span>
        </header>
        <form method="GET" @class(['portal-filter', 'support-filters' => $staff]) role="search">
            @if ($queue)<input type="hidden" name="queue" value="{{ $queue }}">@endif
            <label><flux:icon.magnifying-glass class="size-4"/>
                <input type="search" name="q" placeholder="{{ $staff ? 'Subject, number or member' : 'Subject or request number' }}" aria-label="Search support requests" value="{{ $filters['q'] ?? '' }}" maxlength="100">
            </label>
            @if ($feedback)
                @if (isset($filters['feature']))
                    <input type="hidden" name="feature" value="{{ $filters['feature'] }}">
                @endif
                <select name="kind" aria-label="Feedback type">
                    <option value="">All feedback</option>
                    @foreach (SupportTicket::FEEDBACK as $key => $label)
                        <option value="{{ $key }}" @selected(($filters['kind'] ?? '') === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            @else
                <select name="category" aria-label="Category">
                    <option value="">All categories</option>
                    @foreach (SupportTicket::CATEGORIES as $key => $label)
                        <option value="{{ $key }}" @selected(($filters['category'] ?? '') === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            @endif
            <select name="status" aria-label="Status">
                <option value="">All statuses</option>
                @foreach (SupportTicket::STATUSES as $key => $label)
                    @continue(! $feedback && $queue && $queue !== 'safety' && !in_array($key, ['open', 'in_progress']))
                    <option value="{{ $key }}" @selected(($filters['status'] ?? '') === $key)>{{ $label }}</option>
                @endforeach
            </select>
            @if ($staff)
                <select name="priority" aria-label="Priority">
                    <option value="">All priorities</option>
                    @foreach (SupportTicket::PRIORITIES as $key => $label)
                        <option value="{{ $key }}" @selected(($filters['priority'] ?? '') === $key)>{{ $label }} priority</option>
                    @endforeach
                </select>
                @unless (in_array($queue, ['mine', 'unassigned']))
                    <select name="agent" aria-label="Assignee">
                        <option value="">All assignees</option>
                        <option value="0" @selected(($filters['agent'] ?? '') === '0')>Unassigned</option>
                        @foreach ($agents as $agent)
                            <option value="{{ $agent->id }}" @selected(($filters['agent'] ?? '') == $agent->id)>{{ $agent->name }}</option>
                        @endforeach
                    </select>
                @endunless
                <select name="sort" aria-label="Sort by">
                    @foreach (['deadline' => 'Reply due first', 'priority' => 'Highest priority', 'oldest' => 'Oldest first', 'latest' => 'Recent activity'] as $key => $label)
                        <option value="{{ $key }}" @selected(($filters['sort'] ?? 'deadline') === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            @endif
            <div class="em-row">
                <button type="submit" class="em-btn primary"><flux:icon.funnel class="size-4"/> Filter</button>
                @if (array_filter($filters, 'filled'))<a class="em-link" href="{{ route($prefix.'index', $feedback ? ['queue' => 'feedback'] : []) }}">Clear</a>@endif
            </div>
        </form>
        @if ($staff && $tickets->isNotEmpty())
            @include('support.bulk')
        @endif
        @forelse ($tickets as $ticket)
            @if ($staff)
                <div class="support-queue-row">
                    <input type="checkbox" name="tickets[]" form="support-bulk" x-model="selected" value="{{ $ticket->id }}:{{ $ticket->revision }}" aria-label="Select {{ $ticket->number() }}">
            @endif
            <a class="support-result" href="{{ route($prefix.'show', $ticket) }}">
                <div>
                    <small>{{ $ticket->number() }} · {{ SupportTicket::FEEDBACK[$ticket->feedback_type] ?? SupportTicket::CATEGORIES[$ticket->category] }}</small>
                    <strong>{{ $ticket->subject }}</strong>
                    @if ($staff)
                        <small>{{ $ticket->requester?->name ?? $ticket->guest_name ?? 'Former member' }} · {{ $ticket->assignee?->name ?? 'Unassigned' }}</small>
                    @endif
                </div>
                <span class="em-badge {{ $ticket->waitingForStaff() ? 'pending' : 'active' }}">{{ !$staff && $ticket->status === 'waiting' ? 'Awaiting your reply' : SupportTicket::STATUSES[$ticket->status] }}</span>
                <div>
                    <strong>{{ SupportTicket::PRIORITIES[$ticket->priority] }} priority</strong>
                    @if ($staff && $ticket->response_due_at)
                        <small @class(['support-late' => $ticket->response_due_at->isPast()])>{{ $ticket->response_due_at->isPast() ? 'Overdue' : 'Due' }} · {{ $ticket->response_due_at->diffForHumans() }}</small>
                    @else
                        <small>Updated {{ $ticket->last_activity_at->diffForHumans() }}</small>
                    @endif
                </div>
                <flux:icon.chevron-right class="size-4"/>
            </a>
            @if ($staff)</div>@endif
        @empty
            <div class="em-empty">
                <flux:icon.inbox/>
                <h2>{{ array_filter($filters) ? 'No matching requests' : 'No support requests yet' }}</h2>
                @if (array_filter($filters))
                    <a class="em-link" href="{{ route($prefix.'index') }}">Show all requests →</a>
                @elseif (!$staff)
                    <a class="em-link" href="{{ route('support.create') }}">Ask a question →</a>
                @endif
            </div>
        @endforelse
    </section>
    <div class="mt-5">{{ $tickets->links() }}</div>
</x-employer.layout>
