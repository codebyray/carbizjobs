@php
    use App\Models\SupportTicket;
    $prefix = $staff ? 'admin.support.' : 'support.';
    $title = $staff ? 'Support queue' : 'My requests';
@endphp
<x-employer.layout :title="$title">
    <div class="em-heading">
        <div>
            <h1>{{ $title }}</h1>
            <p>{{ $staff ? 'Requests awaiting a reply appear first, ordered by response deadline.' : 'Read replies, share files and follow the progress of your support requests.' }}</p>
        </div>
        @unless ($staff)
            <a class="em-btn primary" href="{{ route('support.create') }}"><flux:icon.plus class="size-4"/> New request</a>
        @endunless
    </div>
    @if ($staff)
        <div class="portal-metrics">
            @foreach (['active' => ['Needs a reply', 'inbox', 'blue'], 'unassigned' => ['Unassigned', 'users', 'purple'], 'mine' => ['Assigned to me', 'user-circle', 'green'], 'overdue' => ['Overdue', 'clock', 'amber']] as $key => [$label, $icon, $tone])
                <x-portal.metric :icon="$icon" :label="$label" :tone="$tone" :value="$counts[$key]" :href="route('admin.support.index', ['queue' => $key])"/>
            @endforeach
        </div>
    @endif
    <section class="portal-section support-directory">
        <header class="portal-section-title">
            <h2><flux:icon.chat-bubble-left-right class="size-5"/> {{ match ($queue) {
                'active' => 'Needs a reply', 'mine' => 'Assigned to me', 'unassigned' => 'Unassigned', 'overdue' => 'Overdue', default => 'All requests'
            } }}</h2>
            <span class="platform-context">{{ $tickets->total() }} {{ Str::plural('request', $tickets->total()) }}</span>
        </header>
        <form method="GET" class="portal-filter" role="search">
            @if ($queue)<input type="hidden" name="queue" value="{{ $queue }}">@endif
            <label><flux:icon.magnifying-glass class="size-4"/>
                <input type="search" name="q" placeholder="Subject or request number" aria-label="Search support requests" value="{{ $filters['q'] ?? '' }}" maxlength="100">
            </label>
            <select name="category" aria-label="Category">
                <option value="">All categories</option>
                @foreach (SupportTicket::CATEGORIES as $key => $label)
                    <option value="{{ $key }}" @selected(($filters['category'] ?? '') === $key)>{{ $label }}</option>
                @endforeach
            </select>
            <select name="status" aria-label="Status">
                <option value="">All statuses</option>
                @foreach (SupportTicket::STATUSES as $key => $label)
                    @continue($queue && !in_array($key, ['open', 'in_progress']))
                    <option value="{{ $key }}" @selected(($filters['status'] ?? '') === $key)>{{ $label }}</option>
                @endforeach
            </select>
            <button type="submit" class="em-btn primary">Filter</button>
            @if (array_filter($filters))<a class="em-link" href="{{ route($prefix.'index') }}">Clear</a>@endif
        </form>
        @forelse ($tickets as $ticket)
            <a class="support-result" href="{{ route($prefix.'show', $ticket) }}">
                <div>
                    <small>{{ $ticket->number() }} · {{ SupportTicket::CATEGORIES[$ticket->category] }}</small>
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
