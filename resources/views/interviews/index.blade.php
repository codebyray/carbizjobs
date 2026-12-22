<x-employer.layout title="Interviews">
    <div class="em-heading">
        <div>
            <h1>Interviews</h1>
            <p>Review invitations, confirm times and manage schedule changes.</p>
        </div>
        @if ($viewer->can(['employer-portal', 'jobs.own.view', 'applications.own.update']))
            <a class="em-btn primary" href="{{ route('employer.pipeline.index') }}"><flux:icon.view-columns class="size-4"/> Open recruiting pipeline</a>
        @endif
    </div>
    <nav class="em-tabs" aria-label="Interview schedule">
        <a href="{{ route('interviews.index') }}" @if (!$past) aria-current="page" @endif>Upcoming</a>
        <a href="{{ route('interviews.index', ['view'=>'past']) }}" @if ($past) aria-current="page" @endif>History</a>
    </nav>
    @if ($interviews->isEmpty())
        <div class="em-card em-empty">
            <flux:icon.calendar-days class="size-8"/>
            <h2>{{ $past ? 'No past interviews' : 'No upcoming interviews' }}</h2>
            @if ($past)
                <p>Past appointments, expired invitations, cancellations and declines appear here.</p>
            @elseif ($viewer->can(['employer-portal', 'jobs.own.view', 'applications.own.update']))
                <p>Offer times from <a class="em-link" href="{{ route('employer.applicants.index', ['status' => 'interested']) }}">interested applicants</a> or schedule a call from an accepted pipeline connection.</p>
            @else
                <p>Interview times from your applications and accepted connections will appear here.</p>
            @endif
        </div>
    @else
        <div class="em-card em-list">
            @foreach ($interviews as $meeting)
                @php
                    $employer = $meeting->ownerId() === $viewer->id;
                    $time = $meeting->starts_at ?? collect($meeting->availableSlots())->first();
                @endphp
                <a class="listing-line iv-item" href="{{ route('interviews.show', $meeting) }}">
                    <div class="iv-date">
                        @if ($time)
                            {{ $time->setTimezone($meeting->timezone)->format('M') }}
                            <strong>{{ $time->setTimezone($meeting->timezone)->format('j') }}</strong>
                        @else
                            <flux:icon.calendar-days class="size-6"/>
                        @endif
                    </div>
                    <div class="em-main">
                        <strong>{{ $meeting->position() }}</strong>
                        <p>{{ $employer ? $meeting->candidateName().' · ' : '' }}{{ $meeting->companyName() }}</p>
                        <p>{{ \App\Models\Interview::FORMATS[$meeting->format] }} · {{ $meeting->duration }} min</p>
                    </div>
                    <div class="iv-summary">
                        <span class="em-badge {{ $past ? 'draft' : ($meeting->label() === 'Confirmed' ? 'active' : 'pending') }}">{{ $meeting->label() }}</span>
                        @if ($time)
                            <small>{{ !$meeting->starts_at ? 'First option · ' : '' }}{{ $time->setTimezone($meeting->timezone)->format('D, M j · g:i A T') }}</small>
                        @endif
                    </div>
                    <flux:icon.chevron-right class="size-4"/>
                </a>
            @endforeach
        </div>
        {{ $interviews->links() }}
    @endif
</x-employer.layout>
