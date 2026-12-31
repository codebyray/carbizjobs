@php
    $base = Arr::except($filters, ['view', 'due', 'limit']);
    $limit = (int) ($filters['limit'] ?? 12);
    $due = !empty($filters['due']);
@endphp
<div class="pipeline-toolbar">
    <nav class="pipeline-switch" aria-label="Workspace views">
        <a href="{{ route('candidate.applications.board', $base) }}" @if (!$closed && !$due) aria-current="page" @endif>
            <flux:icon.view-columns class="size-4"/> Board{{ !$due ? ' ('.$activeCount.')' : '' }}
        </a>
        <a href="{{ route('candidate.applications.board', ['due'=>1] + $base) }}" @if ($due) aria-current="page" @endif>Due now</a>
        <a href="{{ route('candidate.applications.board', ['view'=>'closed'] + $base) }}" @if ($closed) aria-current="page" @endif>Closed{{ !$due ? ' ('.$closedCount.')' : '' }}</a>
    </nav>
    <a class="em-link text-sm" href="{{ route('candidate.applications.index') }}">Private tracker →</a>
    <div class="pipeline-arrows ms-auto">
        <button class="em-btn compact" type="button" data-lane-shift="-1" aria-label="Previous stage"><flux:icon.chevron-left class="size-4"/></button>
        <button class="em-btn compact" type="button" data-lane-shift="1" aria-label="Next stage"><flux:icon.chevron-right class="size-4"/></button>
    </div>
</div>
@if ($lanes->isEmpty())
    <section class="em-card em-empty">
        <flux:icon.view-columns class="size-7"/>
        @if ($base || $closed || $due)
            <h2>{{ $due ? 'No follow-ups due' : 'No jobs in this view' }}</h2>
            <a class="em-link" href="{{ route('candidate.applications.board') }}">View the board →</a>
        @elseif ($closedCount)
            <h2>No active jobs</h2>
            <a class="em-link" href="{{ route('candidate.applications.board', ['view' => 'closed']) }}">View closed jobs →</a>
        @else
            <h2>Start your job board</h2>
            <p>Save an opening, use Quick Apply or add a job you found elsewhere.</p>
            <a class="em-link" href="{{ route('jobs.index') }}">Explore jobs →</a>
        @endif
    </section>
@else
    <p class="pipeline-hint">{{ $closed ? 'Edit a card to move it back to an active stage.' : ($due ? 'Showing follow-ups due today or earlier in Eastern time.' : 'High priority jobs appear first. Drag a card or choose Edit to change its stage.') }}</p>
    <div class="pipeline-board" role="region" aria-label="Job search stages" tabindex="0">
        @foreach ($stages as $stage)
            @php($lane = $lanes->get($stage->value, collect()))
            <section class="pipeline-lane" data-stage="{{ $stage->value }}" aria-label="{{ $stage->label() }}">
                <header><h2>{{ $stage->label() }}</h2><span>{{ $lane->count() }}</span></header>
                @forelse ($lane->take($limit) as $card)
                    @include('candidate.workspace.card')
                @empty
                    <div class="pipeline-drop">{{ $closed || $due ? 'No jobs here' : 'No jobs yet' }}</div>
                @endforelse
                @if ($lane->count() > $limit)
                    <a class="em-link" href="{{ route('candidate.applications.board', ['limit'=>$limit+12]+$filters) }}#{{ $stage->value }}-more" id="{{ $stage->value }}-more">Show more jobs</a>
                @endif
            </section>
        @endforeach
    </div>
@endif
