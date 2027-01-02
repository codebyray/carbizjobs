<x-employer.layout title="Interviews">
    <div class="em-heading">
        <div>
            <h1>Interviews</h1>
            <p>Review invitations, confirm times and manage schedule changes.</p>
        </div>
        @can('candidate-portal')
            <div class="em-row">
                <a class="em-btn" href="{{ route('interviews.readiness') }}"><flux:icon.chart-bar class="size-4"/> Interview readiness</a>
                <a class="em-btn primary" href="{{ route('interviews.practice.index') }}"><flux:icon.chat-bubble-left-right class="size-4"/> Interview practice</a>
            </div>
        @endcan
        @if ($viewer->can(['employer-portal', 'jobs.own.view', 'applications.own.update']))
            <div class="em-row">
                <a class="em-btn primary" href="{{ route('employer.applicants.index') }}"><flux:icon.inbox class="size-4"/> Open applicants</a>
                <a class="em-btn" href="{{ route('employer.pipeline.index') }}"><flux:icon.view-columns class="size-4"/> Open recruiting pipeline</a>
            </div>
        @endif
    </div>
    @include('interviews.tabs', ['tab' => $attendance ? 'attendance' : ($past ? 'past' : 'upcoming')])
    @unless ($past)
        <p class="mb-4 text-sm">Need to reschedule a cancelled interview? <a class="em-link" href="{{ route('interviews.index', ['view' => 'past']) }}">Open interview history</a></p>
    @endunless
    @if ($assignments->isNotEmpty())
        <section class="em-card em-list">
            <header class="em-heading p-5"><h2>Upcoming assignments</h2><a class="em-link" href="{{ route('interviews.calendar.index') }}">View calendar →</a></header>
            @foreach ($assignments as $assignment)
                <a class="listing-line" href="{{ route('interviews.brief', $assignment) }}">
                    <div class="em-main">
                        <strong>{{ $assignment->listing->title }}</strong>
                        <p>{{ $assignment->roundLabel() }} · {{ $assignment->starts_at->setTimezone($assignment->timezone)->format('D, M j · g:i A T') }}</p>
                    </div>
                    <flux:icon.chevron-right class="size-4"/>
                </a>
            @endforeach
        </section>
    @endif
    @if ($interviews->isEmpty() && $assignments->isEmpty())
        <div class="em-card em-empty">
            <flux:icon.calendar-days class="size-8"/>
            <h2>{{ $attendance ? 'Attendance is up to date' : ($past ? 'No past interviews' : 'No upcoming interviews') }}</h2>
            @if ($attendance)
                <p>Confirmed appointments appear here after they end.</p>
                <a class="em-btn primary" href="{{ route('interviews.scorecards.index') }}">View scorecards</a>
            @elseif ($past)
                <p>Past appointments, expired invitations, cancellations and declines appear here.</p>
            @elseif ($viewer->can(['employer-portal', 'jobs.own.view', 'applications.own.update']))
                <p>Offer times from <a class="em-link" href="{{ route('employer.applicants.index', ['status' => 'interested']) }}">interested applicants</a> or schedule a call from an accepted pipeline connection.</p>
            @else
                <p>Interview times from your applications and accepted connections will appear here.</p>
            @endif
        </div>
    @elseif ($interviews->isNotEmpty())
        <div class="em-card em-list">
            @foreach ($interviews as $meeting)
                @php
                    $employer = $meeting->ownerId() === $viewer->id;
                    $time = $meeting->starts_at ?? ($meeting->booking_until ? null : collect($meeting->availableSlots())->first());
                @endphp
                <div class="prep-row">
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
                            <p>{{ $meeting->roundLabel() }} · {{ \App\Models\Interview::FORMATS[$meeting->format] }} · {{ $meeting->duration }} min</p>
                        </div>
                        <div class="iv-summary">
                            <span class="em-badge {{ $past ? 'draft' : ($meeting->label() === 'Confirmed' ? 'active' : 'pending') }}">{{ $employer ? $meeting->outcome() : $meeting->label() }}</span>
                            @if ($time)
                                <small>{{ !$meeting->starts_at ? 'First option · ' : '' }}{{ $time->setTimezone($meeting->timezone)->format('D, M j · g:i A T') }}</small>
                            @endif
                        </div>
                        <flux:icon.chevron-right class="size-4"/>
                    </a>
                    @if (!$employer && $meeting->isScheduled())
                        @include('interviews.prepare-link')
                    @elseif (!$employer && $meeting->canRecord())
                        @include('interviews.follow-up-link')
                    @endif
                </div>
            @endforeach
        </div>
        {{ $interviews->links() }}
    @endif
</x-employer.layout>
