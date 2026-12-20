<x-board.layout>
    <x-slot:head>
        <x-board.meta :title="$article->title" :description="$article->summary" :canonical="$article->publicUrl()"/>
    </x-slot:head>
    <main class="help">
        <div class="help-strip">
            <div class="board-wrap">
                <nav aria-label="Breadcrumb">
                    <a href="{{ route('help.index') }}">Help Center</a>
                    <flux:icon.chevron-right class="size-4"/>
                    <a href="{{ $article->category->publicUrl() }}">{{ $article->category->name }}</a>
                </nav>
                @include('help.search')
            </div>
        </div>
        <div class="board-wrap help-main help-reader">
            <article class="help-prose">
                <h1>{{ $article->title }}</h1>
                <small>Updated {{ $article->updated_at->format('M j, Y') }}</small>
                <p class="help-answer">{{ $article->summary }}</p>
                {!! $article->content() !!}
            </article>
            <aside>
                <h2>More help</h2>
                <div class="help-list">
                    @foreach ($related as $other)
                        <a href="{{ $other->publicUrl() }}">{{ $other->title }} <flux:icon.chevron-right class="size-4"/></a>
                    @endforeach
                    <a href="{{ route('help.index') }}">Browse all topics <flux:icon.arrow-right class="size-4"/></a>
                </div>
            </aside>
        </div>
    </main>
    <x-board.footer/>
</x-board.layout>
