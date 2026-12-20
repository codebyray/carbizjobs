<x-employer.layout title="Saved jobs">
    <div class="em-heading">
        <div><div class="em-kicker">Candidate dashboard</div><h1>Saved jobs</h1><p>Your bookmarks, newest first.</p></div>
        <a class="em-btn primary" href="{{ route('jobs.index') }}">Find more jobs <flux:icon.arrow-right class="size-4"/></a>
    </div>
    @include('candidate.saved-list')
    {{ $saved->links() }}
</x-employer.layout>
