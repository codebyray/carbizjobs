<x-employer.layout title="Question library">
    <a href="{{ route('employer.templates.index') }}" class="em-link">← Job templates</a>
    <div class="em-heading">
        <div>
            <h1>Question library</h1>
            <p>Reuse screening questions across Quick Apply jobs. Your saved sets are private to your account.</p>
        </div>
        <a class="em-btn primary" href="{{ route('employer.templates.questions.create') }}"><flux:icon.plus class="size-4"/> New question set</a>
    </div>
    <section class="em-card">
        <header class="portal-section-title">
            <h2><flux:icon.bookmark class="size-5"/> My question sets</h2>
            <small>{{ $sets->total() }} saved</small>
        </header>
        @forelse ($sets as $set)
            <article class="listing-line flex-wrap justify-between">
                <div class="em-main">
                    <strong>{{ $set->name }}</strong>
                    <p>{{ count($set->questions) }} {{ Str::plural('question', count($set->questions)) }} · Updated {{ $set->updated_at->diffForHumans() }}</p>
                    <details class="mt-2 text-sm">
                        <summary class="em-link cursor-pointer">Preview questions</summary>
                        @include('employer.screening.preview', ['questions' => $set->questions])
                    </details>
                </div>
                <div class="em-row">
                    @can('jobs.own.update')
                        <a class="em-btn compact" href="{{ route('employer.templates.questions.edit', $set) }}"><flux:icon.pencil class="size-4"/> Edit</a>
                    @endcan
                    @can('jobs.own.delete')
                        <form action="{{ route('employer.templates.questions.destroy', $set) }}" method="POST"
                              data-confirm="Delete “{{ $set->name }}”? Jobs using these questions will stay unchanged.">
                            @csrf @method('DELETE')
                            <button class="em-btn compact danger"><flux:icon.trash class="size-4"/> Delete</button>
                        </form>
                    @endcan
                </div>
            </article>
        @empty
            <p class="p-5">Start with an automotive set below or save questions from a job preview.</p>
        @endforelse
        @if ($sets->hasPages())<div class="p-5">{{ $sets->links() }}</div>@endif
    </section>
    <h2 class="mb-3">Automotive starter sets</h2>
    <div class="grid gap-x-5 lg:grid-cols-2">
        @foreach (config('screening') as $name => $questions)
            <article class="em-card flex flex-col gap-4 p-5">
                <strong>{{ $name }}</strong>
                @include('employer.screening.preview', ['questions' => \App\Support\ScreeningQuestions::definitions($questions)])
                <a class="em-btn compact mt-auto" href="{{ route('employer.templates.questions.create', ['starter' => $name]) }}">
                    <flux:icon.document-duplicate class="size-4"/> Customize set
                </a>
            </article>
        @endforeach
    </div>
</x-employer.layout>
