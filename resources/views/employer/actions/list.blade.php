@unless ($preview)
    <nav class="em-tabs" aria-label="Filter recruiting actions">
        <a href="{{ route('employer.actions.index') }}" @if (!$kind) aria-current="page" @endif>All ({{ $total }})</a>
        @foreach (\App\Services\EmployerActions::FILTERS as $key => $label)
            <a href="{{ route('employer.actions.index', ['kind' => $key]) }}" @if ($kind === $key) aria-current="page" @endif>{{ $label }} ({{ $counts->get($key, 0) }})</a>
        @endforeach
    </nav>
@endunless
<section class="em-card em-list" aria-labelledby="action-heading">
    <header class="portal-section-title">
        <h2 id="action-heading" class="flex-wrap">
            <flux:icon.clipboard-document-check class="size-5"/>
            {{ $preview ? 'Action center' : 'Recruiting tasks' }}
            <span class="em-badge draft">{{ $kind ? $actions->total() : $total }} open</span>
            @if ($overdue)<span class="em-badge rejected">{{ $overdue }} overdue</span>@endif
        </h2>
        @if ($preview)
            <a class="em-link" href="{{ route('employer.actions.index') }}">View all actions <flux:icon.arrow-right class="size-4"/></a>
        @else
            <small>All times Eastern</small>
        @endif
    </header>
    @if ($preview && $counts->get('follow'))
        <a href="{{ route('employer.actions.index', ['kind' => 'follow']) }}" class="em-link block px-5 py-3 text-sm">
            {{ $counts->get('follow') }} recruiting {{ Str::plural('follow-up', $counts->get('follow')) }} due →
        </a>
    @endif
    @forelse ($actions as $action)
        @php
            $due = $action['due'];
            $late = $due->lte($now);
            $today = $due->isSameDay($now);
        @endphp
        <a class="listing-line recruiting-action" href="{{ route(...$action['target']) }}">
            <span class="em-main">
                <strong>{{ $action['name'] }}</strong>
                <span class="block text-sm text-[var(--muted)]">{{ $action['job'] }} · {{ $action['company'] }}</span>
            </span>
            <time class="em-badge {{ $late ? 'rejected' : ($today ? 'pending' : 'draft') }}" datetime="{{ $due->toIso8601String() }}">
                {{ $late ? 'Overdue' : 'Due' }} {{ $today ? 'today' : $due->format('M j') }}{{ $action['kind'] === 'follow' ? '' : ' · '.$due->format('g:i A').' ET' }}
            </time>
            <span class="em-btn compact">{{ $action['label'] }} <flux:icon.arrow-right class="size-4"/></span>
        </a>
    @empty
        <div class="em-row px-5 py-6">
            <flux:icon.check-circle class="size-5 text-[var(--positive)]"/>
            @if ($actions->currentPage() > 1)
                <a class="em-link" href="{{ $actions->url(1) }}">Return to the first page</a>
            @else
                <p>{{ $kind ? 'No tasks in this category.' : 'You’re caught up. No recruiting tasks are waiting.' }}</p>
            @endif
        </div>
    @endforelse
</section>
@if (!$preview && $actions->hasPages())
    {{ $actions->links() }}
@endif
