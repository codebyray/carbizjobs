<x-board.layout>
    <x-slot:head>
        <meta name="robots" content="noindex">
        <title>Report a job | Car Business Jobs</title>
    </x-slot:head>

    <main class="employer em-editor px-5 pt-6">
        <a class="em-link" href="{{ $job->publicUrl() }}">← Back to job</a>
        <div class="em-heading"><div><h1>Report a job</h1><p>{{ $job->title }}</p></div></div>
        <form class="em-card em-fields" method="POST" action="{{ route('jobs.report.store',[$kind,$job->id]) }}">
            @csrf
            <x-board.report-fields/>
            <div class="em-row">
                <button class="em-btn primary">Send report</button>
                <a class="em-link" href="{{ $job->publicUrl() }}">Cancel</a>
            </div>
        </form>
    </main>
</x-board.layout>
