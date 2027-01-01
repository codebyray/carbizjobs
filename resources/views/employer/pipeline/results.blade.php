@include('contacts.composer')
@php
    $finalistLinks = \App\Models\Finalist::links(auth()->user(), $entries->map(fn ($card) => [$card->job_listing_id, $card->submission?->user_id ?? $card->profile?->user_id]));
@endphp
<nav class="em-tabs pipeline-tabs" aria-label="Recruiting follow-ups">
    @foreach ([''=>'All candidates', 'scheduled'=>'Follow-ups', 'due'=>'Due now', 'overdue'=>'Overdue'] as $key=>$label)
        <a href="{{ route('employer.pipeline.index', array_filter(['follow'=>$key] + ($key === '' ? Arr::except($filters, 'mine') : $filters), fn ($value) => filled($value))) }}" @if (($filters['follow'] ?? '') === $key && ($key !== '' || empty($filters['mine']))) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
    <a href="{{ route('employer.pipeline.index', ['mine'=>empty($filters['mine']) ? 1 : null]+$filters) }}" @if (!empty($filters['mine'])) aria-current="page" @endif>{{ empty($filters['mine']) ? 'Assigned to me' : 'Assigned to me ×' }}</a>
</nav>
<div class="pipeline-toolbar">
    <strong>{{ $counts->sum() }} {{ Str::plural('entry', $counts->sum()) }}</strong>
    <nav class="pipeline-switch" aria-label="Pipeline view">
        @foreach (['board' => 'view-columns', 'list' => 'list-bullet'] as $mode => $icon)
            <a href="{{ route('employer.pipeline.index', ['view' => $mode] + $filters) }}" @if ($board === ($mode === 'board')) aria-current="page" @endif>
                <flux:icon :icon="$icon" class="size-4"/> {{ ucfirst($mode) }}
            </a>
        @endforeach
    </nav>
    @if ($board && count($stages) > 1 && $counts->sum())
        <div class="pipeline-arrows">
            <button type="button" data-shift="-1" aria-label="Previous stage"><flux:icon.chevron-left class="size-4"/></button>
            <button type="button" data-shift="1" aria-label="Next stage"><flux:icon.chevron-right class="size-4"/></button>
        </div>
    @endif
</div>
@if (!$counts->sum())
    <div class="em-card em-empty">
        <flux:icon.view-columns class="size-7"/>
        @if (Arr::except($filters, ['view']))
            <h2>No matches in this view</h2>
            <a class="em-link" href="{{ route('employer.pipeline.index', ['view' => $board ? 'board' : 'list']) }}">Clear filters →</a>
        @else
            <h2>No candidates in your pipeline yet</h2>
            <p>Add a Quick Apply applicant or choose someone from your shortlists or contact requests.</p>
            <div class="em-row">
                <a class="em-btn primary" href="{{ route('employer.applicants.index') }}">View applicants</a>
                <a class="em-link" href="{{ route('employer.shortlists.index') }}">View shortlists →</a>
            </div>
        @endif
    </div>
@elseif ($board)
    @if ($entries->contains(fn ($entry) => $editable->contains($entry->employer_id)))
        <p class="pipeline-hint">{{ count($stages) > 1 ? 'Drag cards between stages or use the stage menu on each card.' : 'Use the stage menu on each card. Moved candidates leave this filtered view.' }}</p>
    @endif
    <div class="pipeline-board" tabindex="0" role="region" aria-label="Hiring stages">
        @foreach ($stages as $stage)
            @php
                $lane = $entries->filter(fn ($entry) => $entry->stage === $stage);
                $total = $counts->get($stage->value, 0);
            @endphp
            <section class="pipeline-lane" data-stage="{{ $stage->value }}">
                <header>
                    <h2>{{ $stage->label() }}</h2><span>{{ $total }}</span>
                </header>
                @forelse ($lane as $card)
                    @include('employer.pipeline.card')
                @empty
                    <div class="pipeline-drop">No candidates</div>
                @endforelse
                @if ($total > $lane->count())
                    <a class="em-link" href="{{ route('employer.pipeline.index', ['stage' => $stage->value, 'view' => 'list'] + $filters) }}">View all {{ $total }} →</a>
                @endif
            </section>
        @endforeach
    </div>
@else
    <section class="em-card pipeline-list" aria-label="Pipeline entries">
        @foreach ($entries as $card)
            @include('employer.pipeline.card')
        @endforeach
    </section>
    {{ $entries->links() }}
@endif
