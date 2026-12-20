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
                <form id="article-feedback" class="help-feedback" method="POST" action="{{ route('help.feedback', $article->slug) }}"
                    aria-labelledby="feedback-question">
                    @csrf
                    <div>
                        <strong id="feedback-question">Was this article helpful?</strong>
                        <span>Your feedback helps us improve our guides.</span>
                    </div>
                    <div class="help-vote-buttons">
                        <button type="submit" name="helpful" value="1" aria-pressed="{{ $vote === true ? 'true' : 'false' }}">
                            <flux:icon.hand-thumb-up class="size-4"/> Yes
                        </button>
                        <button type="submit" name="helpful" value="0" aria-pressed="{{ $vote === false ? 'true' : 'false' }}">
                            <flux:icon.hand-thumb-down class="size-4"/> No
                        </button>
                    </div>
                </form>
            </article>
            <aside>
                @include('support.contact')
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
