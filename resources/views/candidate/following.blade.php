<x-employer.layout title="Following">
    <div class="em-heading">
        <div>
            <h1>Employers you follow</h1>
            @include('candidate.delivery', ['topic' => App\Enums\NoticeTopic::Following])
        </div>
        <div class="em-row">
            @can('jobs.view')
                <a class="em-btn" href="{{ route('candidate.employers.index') }}">Employer matches</a>
            @endcan
            <a class="em-btn primary" href="{{ route('companies.index') }}">Browse companies <flux:icon.arrow-right class="size-4"/></a>
        </div>
    </div>
    @include('candidate.follow-list', ['compact' => false])
    {{ $follows->links() }}
</x-employer.layout>
