<nav class="em-tabs iv-tabs" aria-label="Interview schedule">
    <a href="{{ route('interviews.index') }}" @if ($tab === 'upcoming') aria-current="page" @endif>Upcoming</a>
    @can('applications.own.update')
        <a href="{{ route('interviews.availability') }}" @if ($tab === 'availability') aria-current="page" @endif>Availability</a>
    @endcan
    @if (auth()->user()->can(['employer-portal', 'jobs.own.view']))
        <a href="{{ route('interviews.calendar.index') }}" @if ($tab === 'calendar') aria-current="page" @endif>Calendar</a>
        <a href="{{ route('interviews.index', ['view' => 'attendance']) }}" @if ($tab === 'attendance') aria-current="page" @endif>Attendance</a>
        <a href="{{ route('interviews.scorecards.index') }}" @if ($tab === 'scorecards') aria-current="page" @endif>Scorecards</a>
    @endif
    <a href="{{ route('interviews.index', ['view' => 'past']) }}" @if ($tab === 'past') aria-current="page" @endif>History</a>
</nav>
