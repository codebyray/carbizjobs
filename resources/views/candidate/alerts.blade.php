<x-employer.layout title="Job alerts">
    <div class="em-heading">
        <div>
            <div class="em-kicker">Candidate dashboard</div>
            <h1>Job alerts</h1>
            <p>New matches will go to {{ auth()->user()->email }}.</p>
        </div>
        @can('job-alerts.own.create')
            <a class="em-btn primary" href="{{ route('candidate.alerts.create') }}"><flux:icon.plus class="size-4"/> New alert</a>
        @endcan
    </div>
    @include('candidate.alert-list',['compact'=>false])
    {{ $alerts->links() }}
</x-employer.layout>
