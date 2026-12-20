<x-employer.layout title="Following">
    <div class="em-heading">
        <div>
            <h1>Employers you follow</h1>
            @include('candidate.delivery', ['topic' => App\Enums\NoticeTopic::Following])
        </div>
        @if ($follows->isNotEmpty())
            <a class="em-btn primary" href="{{ route('companies.index') }}">Browse companies <flux:icon.arrow-right class="size-4"/></a>
        @endif
    </div>
    @include('candidate.follow-list', ['compact' => false])
    {{ $follows->links() }}
</x-employer.layout>
