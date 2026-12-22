<x-employer.layout title="Interview assignment">
    <div class="em-editor">
        <a class="em-link" href="{{ route('interviews.calendar.index', ['date' => $meeting->starts_at->setTimezone($meeting->timezone)->toDateString(), 'zone' => $meeting->timezone]) }}">← Interview calendar</a>
        <div class="em-heading">
            <div><h1>{{ $meeting->listing->title }}</h1><p>{{ $meeting->roundLabel() }}</p></div>
            <span class="em-badge active">Assigned to you</span>
        </div>
        <section class="em-card em-fields iv-form">
            <h2>Confirmed appointment</h2>
            <div class="iv-time"><flux:icon.calendar-days class="size-5"/> @include('interviews.time', ['time' => $meeting->starts_at])</div>
            <strong>{{ \App\Models\Interview::FORMATS[$meeting->format] }} · {{ $meeting->duration }} min</strong>
            @if ($meeting->format === 'video')
                <a class="em-btn primary" href="{{ $meeting->location }}" target="_blank" rel="noopener noreferrer"><flux:icon.video-camera class="size-4"/> Join video call</a>
            @else
                <p>{{ $meeting->location }}</p>
            @endif
            <p>The listing owner handles changes. Access to these details ends when the interview ends or your assignment is removed. Once the owner marks the interview completed, you can share feedback under Interviews → Scorecards.</p>
        </section>
    </div>
</x-employer.layout>
