<x-employer.layout title="New hire workspace">
    <div class="em-heading">
        <div>
            <h1>New hire workspace</h1>
            <p>{{ $viewer->can('employer-portal') ? 'Coordinate start dates, reporting locations and hiring contacts for confirmed hires.' : 'Review where to report, when to start and who to contact for your new job.' }}</p>
        </div>
        <div class="em-row">
            @if ($viewer->can(['employer-portal', 'jobs.own.view', 'applications.own.update']))
                <a class="em-btn primary" href="{{ route('hires.templates.index') }}"><flux:icon.clipboard-document-list class="size-4"/> Checklist templates</a>
            @endif
            @if ($viewer->can(['employer-portal', 'jobs.own.view', 'applications.own.view']))
                <a class="em-btn" href="{{ route('employer.analytics.recruiting') }}#outcomes"><flux:icon.chart-bar class="size-4"/> Hiring outcomes</a>
            @endif
            <a class="em-btn" href="{{ route('offers.index') }}"><flux:icon.briefcase class="size-4"/> Job offers</a>
        </div>
    </div>
    <nav class="em-tabs" aria-label="Onboarding status">
        @foreach (['all' => ['All', $counts->sum()], 'action' => ['Needs you', $counts[1] ?? 0], 'waiting' => ['Waiting', $counts[2] ?? 0], 'ready' => ['Complete', $counts[3] ?? 0], 'withdrawn' => ['Withdrawn', $counts[4] ?? 0]] as $key => [$label, $count])
            <a href="{{ route('hires.index', $key === 'all' ? [] : ['view' => $key]) }}" @if ($filter === $key) aria-current="page" @endif>{{ $label }} ({{ $count }})</a>
        @endforeach
    </nav>
    <section class="em-card em-list" aria-label="Confirmed hires">
        @forelse ($hires as $hire)
            @php
                $terms = $hire->offer->terms;
                $owner = $hire->isOwner($viewer);
                $date = $hire->startDay();
                $next = $hire->tasks->where('assignee', $owner ? 'employer' : 'candidate')->firstWhere('completed_at', null)?->dueOn($date);
            @endphp
            <a class="listing-line hire-row" href="{{ route('hires.show', $hire) }}">
                <time class="hire-date" datetime="{{ $date->toDateString() }}">{{ $date->format('M') }}<strong>{{ $date->format('j') }}</strong></time>
                <div class="em-main">
                    <strong>{{ $owner ? $terms['candidate'] : $terms['title'] }}</strong>
                    <p>{{ $owner ? $terms['title'].' · ' : '' }}{{ $terms['company'] }}</p>
                    <small>{{ $hire->stage === 'setup' ? 'Offer start date' : 'Start date' }} · {{ $date->format('M j, Y') }}</small>
                </div>
                <div class="hire-summary">
                    @if ($hire->candidate_withdrew_at)
                        <span class="em-badge rejected">Withdrawn</span>
                        <small>Withdrawn on {{ $hire->candidate_withdrew_at->setTimezone($date->timezone)->format('M j, Y') }}</small>
                    @else
                        <strong>{{ $hire->nextStep($viewer) }}</strong>
                        @if ($next)
                            <span class="text-sm">
                                @if ($next->toDateString() < now($date->timezone)->toDateString())
                                    <span class="em-badge rejected">Overdue</span>
                                @endif
                                Next due {{ $next->format('M j, Y') }}
                            </span>
                        @endif
                        <div class="flex items-center gap-3">
                            <progress value="{{ $hire->progress() }}" max="{{ $hire->stepCount() }}" aria-label="Onboarding progress"></progress>
                            <small>{{ $hire->progress() }} of {{ $hire->stepCount() }}</small>
                        </div>
                    @endif
                </div>
                <flux:icon.chevron-right class="size-4"/>
            </a>
        @empty
            <div class="em-empty">
                <flux:icon.clipboard-document-check class="size-7"/>
                @if (!$counts->sum())
                    <h2>No confirmed hires yet</h2>
                    <p>Once the employer confirms a hire on an accepted offer, both people can prepare for the first day here.</p>
                    <a class="em-link" href="{{ route('offers.index', ['view' => 'accepted']) }}">View accepted offers →</a>
                @else
                    <h2>No hires in this view</h2>
                    <a class="em-link" href="{{ route('hires.index') }}">Show all hires →</a>
                @endif
            </div>
        @endforelse
    </section>
    {{ $hires->links() }}
</x-employer.layout>
