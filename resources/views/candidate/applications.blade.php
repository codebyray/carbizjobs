<x-employer.layout title="Applications">
    <div class="em-heading">
        <div>
            <h1>Application tracker</h1>
            <p>Saved jobs and notes are private. To see applications you sent here, visit <a class="em-link" href="{{ route('candidate.submissions.index') }}">Submitted applications</a>.</p>
        </div>
        <div class="em-row">
            <a class="em-btn" href="{{ route('candidate.applications.board') }}"><flux:icon.view-columns class="size-4"/> Job workspace</a>
            <a class="em-btn primary" href="{{ route('jobs.index') }}"><flux:icon.magnifying-glass class="size-4"/> Find jobs</a>
        </div>
    </div>
    <nav class="em-tabs application-tabs" aria-label="Filter applications by status">
        <a href="{{ route('candidate.applications.index') }}" @if ($filter === 'active') aria-current="page" @endif>Active <span>{{ $active }}</span></a>
        @foreach (App\Enums\ApplicationStatus::cases() as $status)
            <a href="{{ route('candidate.applications.index', ['status' => $status->value]) }}" @if ($filter === $status->value) aria-current="page" @endif>
                {{ $status->label() }} <span>{{ $counts[$status->value] ?? 0 }}</span>
            </a>
        @endforeach
    </nav>
    <form class="application-select" method="GET" action="{{ route('candidate.applications.index') }}">
        <select name="status" aria-label="Filter applications by status" onchange="this.form.requestSubmit()">
            <option value="active" @selected($filter === 'active')>Active ({{ $active }})</option>
            @foreach (App\Enums\ApplicationStatus::cases() as $status)
                <option value="{{ $status->value }}" @selected($filter === $status->value)>{{ $status->label() }} ({{ $counts[$status->value] ?? 0 }})</option>
            @endforeach
        </select>
        <noscript><button class="em-btn">Filter</button></noscript>
    </form>
    <section class="portal-section">
        <header class="portal-section-title">
            <h2>
                <flux:icon.clipboard-document-list class="size-5"/>
                {{ $reminders ? 'Scheduled follow-ups' : ($filter === 'active' ? 'Active jobs' : ucfirst($filter)) }}
            </h2>
            @if (! in_array($filter, ['archived', 'rejected']))
                <a class="em-link" href="{{ route('candidate.applications.index', ['status' => $filter, 'reminders' => $reminders ? null : 1]) }}">
                    <flux:icon.calendar-days class="size-4"/> {{ $reminders ? 'Show all' : 'Follow-ups only' }}
                </a>
            @endif
        </header>
        @if ($applications->isNotEmpty())
            @include('candidate.application-list')
        @else
            <div class="em-empty">
                <flux:icon.clipboard-document-list class="size-8"/>
                @if ($counts->sum() === 0)
                    <h2>Start tracking a job</h2>
                    <p>Save a job or select Track application on a listing to add private notes and follow-up reminders.</p>
                    <a class="em-link" href="{{ route('jobs.index') }}">Browse openings →</a>
                @elseif ($reminders)
                    <h2>No follow-ups scheduled</h2>
                    <p>Open a job in the tracker and choose a follow-up date to get a reminder.</p>
                    <a class="em-link" href="{{ route('candidate.applications.index') }}">View active jobs →</a>
                @else
                    <h2>{{ $filter === 'active' ? 'No active jobs' : 'No jobs with this status' }}</h2>
                    <p>Choose another status to see your other jobs.</p>
                @endif
            </div>
        @endif
    </section>
    <div class="mt-5">{{ $applications->links() }}</div>
    <p class="mt-5 text-sm">Only you can see your tracker. <a class="em-link" href="{{ route('notifications.preferences') }}">Manage reminders</a></p>
</x-employer.layout>
