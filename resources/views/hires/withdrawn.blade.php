@php
    $terms = $hire->offer->terms;
    $owner = $hire->isOwner($viewer);
@endphp
<x-employer.layout title="New hire workspace">
    <div class="em-heading">
        <a class="em-link" href="{{ route('hires.index') }}">← New hire workspace</a>
        <a class="em-btn compact" href="{{ route('offers.show', $hire) }}"><flux:icon.document-text class="size-4"/> View accepted offer</a>
    </div>
    <article class="em-card em-fields">
        <div><span class="em-badge rejected">Withdrawn</span></div>
        <h1>{{ $terms['title'] }} · {{ $terms['company'] }}</h1>
        <p>{{ $owner ? $terms['candidate'] : 'You' }} withdrew before starting on {{ $hire->candidate_withdrew_at->setTimezone($terms['fields']['zone'])->format('M j, Y · g:i A T') }}.</p>
        <p>Onboarding is closed and reminders have stopped. The original offer remains available for your records.</p>
    </article>
</x-employer.layout>
