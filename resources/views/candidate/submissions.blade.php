<x-employer.layout title="Submitted applications">
    <div class="em-heading">
        <div>
            <h1>Submitted applications</h1>
            <p>Open an application to see its timeline and next steps. Organize all your jobs in your <a class="em-link" href="{{ route('candidate.applications.board') }}">job workspace</a>. For applications without a job listing, visit <a class="em-link" href="{{ route('candidate.general.index') }}">General applications</a>.</p>
        </div>
        <div class="em-row">
            @can('profile.own.view')
                <a class="em-btn" href="{{ route('candidate.applications.readiness') }}"><flux:icon.chart-bar class="size-4"/> Application readiness</a>
            @endcan
            @can('applications.own.update')
                <a class="em-btn" href="{{ route('candidate.hiring-feedback.index') }}"><flux:icon.star class="size-4"/> Hiring feedback</a>
            @endcan
            <a class="em-btn primary" href="{{ route('jobs.index') }}"><flux:icon.magnifying-glass class="size-4"/> Find jobs</a>
        </div>
    </div>
    <section class="em-card submission-panel" aria-label="Application history">
        @forelse ($submissions as $entry)
            @include('candidate.submission-row')
        @empty
            <div class="em-empty">
                <flux:icon.paper-airplane class="size-7"/>
                <h2>No applications yet</h2>
                <p>Choose “Quick Apply” on a listing to send your first application.</p>
            </div>
        @endforelse
    </section>
    {{ $submissions->links() }}
</x-employer.layout>
