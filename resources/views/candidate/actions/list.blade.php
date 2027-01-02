@unless ($preview)
    <nav class="em-tabs" aria-label="Filter candidate actions">
        <a href="{{ route('candidate.actions.index') }}" @if (!$kind) aria-current="page" @endif>All ({{ $total }})</a>
        @foreach (\App\Services\CandidateActions::FILTERS as $key => $label)
            <a href="{{ route('candidate.actions.index', ['kind' => $key]) }}" @if ($kind === $key) aria-current="page" @endif>{{ $label }} ({{ $counts->get($key, 0) }})</a>
        @endforeach
    </nav>
@endunless
<section class="em-card em-list" aria-labelledby="candidate-actions-heading">
    <header class="portal-section-title">
        <h2 id="candidate-actions-heading" class="flex-wrap">
            <flux:icon.clipboard-document-check class="size-5"/>
            {{ $preview ? 'Action center' : 'Your next steps' }}
            <span class="em-badge draft">{{ $actions->total() }} open</span>
        </h2>
        @if ($preview)
            <a class="em-link" href="{{ route('candidate.actions.index') }}">View all actions <flux:icon.arrow-right class="size-4"/></a>
        @else
            <div class="em-row"><x-portal.live-status /><small>All times Eastern</small></div>
        @endif
    </header>
    @if ($preview && $counts->get('follow'))
        <a href="{{ route('candidate.actions.index', ['kind' => 'follow']) }}" class="em-link block px-5 py-3 text-sm">
            {{ $hasInterviewFollowUps ? 'Follow-ups' : 'Application follow-ups' }} ({{ $counts->get('follow') }}) →
        </a>
    @endif
    @forelse ($actions as $action)
        @php
            $at = $action['at'];
            $follow = $action['kind'] === 'follow';
            $urgent = in_array($action['kind'], ['offer', 'schedule'], true) && $at->lte($soon);
            $late = $follow && $at->lt($now);
            $date = $at->isSameDay($now) ? 'today' : $at->format($at->year === $now->year ? 'M j' : 'M j, Y');
            $stamp = match ($action['kind']) {
                'offer' => 'Expires '.$date.' · '.$at->format('g:i A').' ET',
                'schedule' => 'Respond by '.$at->format('g:i A').' ET '.($date === 'today' ? $date : 'on '.$date),
                'follow' => ($late ? 'Overdue · ' : 'Due ').$date,
                default => 'Received '.$date,
            };
            $icon = match ($action['kind']) {
                'offer' => 'briefcase', 'question' => 'chat-bubble-left-right', 'invitation' => 'envelope',
                'schedule' => 'calendar-days', 'follow' => 'bell',
            };
        @endphp
        <a class="listing-line recruiting-action" href="{{ route($action['route'], $action['id']) }}{{ $action['kind'] === 'question' ? '#application-answer' : '' }}">
            <span class="em-main flex items-center gap-3">
                <span class="hidden size-10 shrink-0 items-center justify-center rounded-xl bg-[var(--soft)] text-[var(--blue)] sm:flex">
                    <flux:icon :icon="$icon" class="size-5"/>
                </span>
                <span class="min-w-0 [overflow-wrap:anywhere]">
                    <strong>{{ $action['job'] }}</strong>
                    <span class="block text-sm text-[var(--muted)]">{{ $action['company'] }}</span>
                </span>
            </span>
            <time class="em-badge {{ $late ? 'rejected' : ($urgent || ($follow && $at->isSameDay($now)) ? 'pending' : 'draft') }}"
                  datetime="{{ $follow ? $at->toDateString() : $at->toIso8601String() }}">{{ $stamp }}</time>
            <span @class(['em-btn compact', 'primary' => $urgent])>{{ $action['label'] }} <flux:icon.arrow-right class="size-4"/></span>
        </a>
    @empty
        <div class="em-row px-5 py-5">
            <flux:icon.check-circle class="size-5 text-[var(--positive)]"/>
            <p>{{ $kind ? 'No open actions in this category.' : 'You’re caught up. No replies or follow-ups are waiting.' }}</p>
        </div>
    @endforelse
</section>
@if (!$preview && $actions->hasPages())
    {{ $actions->links() }}
@endif
