@php
    $canEdit = auth()->user()->can('applications.own.update') && ($card['tracked'] || auth()->user()->can('applications.own.create'));
    $target = [$card['source'], $card['id']];
@endphp
<article class="pipeline-card workspace-card" data-key="{{ $card['key'] }}"
    @if ($canEdit)
        draggable="true" data-revision="{{ $card['revision'] }}" data-url="{{ route('candidate.applications.save-card', $target) }}"
    @endif>
    <div class="pipeline-meta">
        <span class="workspace-source">{{ $card['origin'] }}</span>
        @if ($card['priority'] !== 'normal')
            <span class="em-badge {{ $card['priority'] === 'high' ? 'pending' : 'draft' }}">{{ ucfirst($card['priority']) }}</span>
        @endif
    </div>
    <div class="pipeline-job">
        <strong>{{ $card['title'] }}</strong>
        <span>{{ $card['company'] }}</span>
        @if ($card['via'])<small class="block mt-1">via {{ $card['via'] }}</small>@endif
        @if ($card['actual'])
            <small class="block mt-1">Application · {{ $card['actual'] }}</small>
        @endif
    </div>
    <div class="workspace-dates">
        @if ($card['follow'])
            <span @class(['application-due' => $card['follow'] <= $today])>
                <flux:icon.bell class="size-4"/>
                {{ $card['follow'] === $today ? 'Due today' : (($card['follow'] < $today ? 'Overdue · ' : 'Follow up · ').\Carbon\CarbonImmutable::parse($card['follow'])->format('M j, Y')) }}
            </span>
        @elseif ($card['applied'])
            <span><flux:icon.paper-airplane class="size-4"/> Applied {{ \Carbon\CarbonImmutable::parse($card['applied'])->format('M j, Y') }}</span>
        @endif
        @if ($card['hasNotes'])<span><flux:icon.document-text class="size-4"/> Private notes</span>@endif
    </div>
    <div class="pipeline-meta">
        @if ($card['url'])
            <a class="em-link" href="{{ $card['url'] }}">{{ $card['actual'] ? 'Timeline' : 'View job' }} →</a>
        @endif
        @if ($canEdit)
            <button type="button" class="em-btn compact ms-auto" data-editor="{{ route('candidate.applications.editor', $target) }}" aria-haspopup="dialog" aria-label="Edit {{ $card['title'] }}">
                <flux:icon.pencil-square class="size-4"/> Edit
            </button>
        @endif
    </div>
</article>
