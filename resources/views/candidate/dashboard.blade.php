<x-employer.layout title="Candidate dashboard">
    <div class="em-heading">
        <div>
            <div class="em-kicker">Candidate dashboard</div>
            <h1>Welcome, {{ Str::before($user->name, ' ') }}</h1>
            <p>Keep track of openings and get new matches in your inbox.</p>
        </div>
        <a class="em-btn primary" href="{{ route('jobs.index') }}"><flux:icon.magnifying-glass class="size-4"/> Find jobs</a>
    </div>
    @can('jobs.saved.view')
        <div class="em-heading"><h2>Recently saved</h2><a class="em-link" href="{{ route('candidate.saved') }}">All saved jobs →</a></div>
        @include('candidate.saved-list')
    @endcan
    @can('job-alerts.own.view')
        <div class="em-heading"><h2>Job alerts</h2><a class="em-link" href="{{ route('candidate.alerts.index') }}">Manage alerts →</a></div>
        @include('candidate.alert-list',['compact'=>true])
    @endcan
    <div class="em-footer">
        <a href="{{ route('profile.edit') }}">Profile</a>
        <a href="{{ route('security.edit') }}">Security</a>
    </div>
</x-employer.layout>
