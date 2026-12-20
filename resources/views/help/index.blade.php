@php
    $title = isset($category) ? $category->name : 'Help Center';
    $description = $category->description ?? 'Find answers about automotive job searches, applications, employer listings and your Car Business Jobs account.';
    $page = isset($results) ? $results->currentPage() : 1;
    $url = isset($category) ? $category->publicUrl() : route('help.index');
    $canonical = isset($category) && $page > 1 ? $url.'?page='.$page : $url;
@endphp
<x-board.layout>
    <x-slot:head>
        <x-board.meta :title="$title" :description="$description" :canonical="$canonical" :indexable="isset($category) || !isset($results)"/>
    </x-slot:head>
    <main class="help">
        <section class="board-hero" style="--hero-image: url('{{ asset('images/automotive.webp') }}')">
            <div class="board-wrap">
                @if (isset($results))
                    <a href="{{ route('help.index') }}" class="help-back">← Help Center</a>
                @else
                    <div class="help-label">Help Center</div>
                @endif
                <h1>{{ $category->name ?? (isset($results) ? 'Search help articles' : 'How can we help?') }}</h1>
                @include('help.search')
            </div>
        </section>
        <div class="board-wrap help-main">
            @isset($results)
                <div class="help-results">
                    @unless (isset($category))
                        <nav aria-label="Filter by audience" class="help-tabs">
                            @foreach (['' => 'All articles', 'candidate' => 'Candidates', 'employer' => 'Employers'] as $who => $label)
                                <a href="{{ route('help.index', array_filter(['q' => $search, 'audience' => $who], fn ($value) => $value !== '')) }}" @if ((string) $audience === $who) aria-current="page" @endif>{{ $label }}</a>
                            @endforeach
                        </nav>
                    @endunless
                    <h2>{{ $results->total() }} {{ Str::plural('article', $results->total()) }}{{ $search !== '' ? ' for “'.$search.'”' : '' }}</h2>
                    @if (isset($category))<p>{{ $category->description }}</p>@endif
                    <div class="help-list">
                        @forelse ($results as $article)
                            <a href="{{ $article->publicUrl() }}">
                                <div>
                                    @unless (isset($category))<small>{{ $article->category->name }}</small>@endunless
                                    <strong>{{ $article->title }}</strong>
                                    <p>{{ $article->summary }}</p>
                                </div>
                                <flux:icon.chevron-right class="size-4"/>
                            </a>
                        @empty
                            <div class="help-empty">Try fewer words or <a href="{{ route('help.index') }}">browse all topics</a>.</div>
                        @endforelse
                    </div>
                    {{ $results->links() }}
                </div>
            @else
                @if ($categories->isEmpty())
                    <div class="help-empty">We’re preparing our first guides. Visit <a href="{{ route('jobs.index') }}">Find jobs</a> or <a href="{{ route('employers') }}">For employers</a> to get started.</div>
                @else
                    <h2>Browse by topic</h2>
                    <div class="help-topics">
                        @foreach ($categories as $topic)
                            <a href="{{ $topic->publicUrl() }}">
                                <span><flux:icon :icon="$topic->icon" class="size-6"/></span>
                                <h3>{{ $topic->name }}</h3>
                                <p>{{ $topic->description }}</p>
                                <strong>{{ $topic->published_articles_count }} {{ Str::plural('article', $topic->published_articles_count) }} <flux:icon.arrow-right class="size-4"/></strong>
                            </a>
                        @endforeach
                    </div>
                    <div class="help-columns">
                        <section>
                            <h2>Popular articles</h2>
                            <div class="help-list">
                                @foreach ($popular as $article)
                                    <a href="{{ $article->publicUrl() }}"><flux:icon.document-text class="size-5"/>{{ $article->title }}<flux:icon.chevron-right class="size-4"/></a>
                                @endforeach
                            </div>
                        </section>
                        @if ($faqs->isNotEmpty())
                            <section x-data="{ tab: 'candidate' }">
                                <h2>Frequently asked questions</h2>
                                <div class="help-list">
                                    <div class="help-tabs" role="group" aria-label="Questions by audience">
                                        @foreach (['candidate' => 'Candidates', 'employer' => 'Employers'] as $who => $label)
                                            <button type="button" @click="tab = '{{ $who }}'" :aria-pressed="tab === '{{ $who }}'">{{ $label }}</button>
                                        @endforeach
                                    </div>
                                    @foreach (['candidate', 'employer'] as $who)
                                        <div x-show="tab === '{{ $who }}'" @if ($who === 'employer') x-cloak @endif>
                                            @foreach ($faqs->whereIn('audience', [$who, 'everyone']) as $article)
                                                <details>
                                                    <summary>{{ $article->title }}<flux:icon.chevron-down class="size-4"/></summary>
                                                    <p>{{ $article->summary }} <a href="{{ $article->publicUrl() }}">Read guide →</a></p>
                                                </details>
                                            @endforeach
                                            <a href="{{ route('help.index', ['audience' => $who]) }}">All {{ $who }} guides <flux:icon.arrow-right class="size-4"/></a>
                                        </div>
                                    @endforeach
                                </div>
                            </section>
                        @endif
                    </div>
                @endif
            @endisset
            @include('support.contact')
        </div>
    </main>
    <x-board.footer/>
</x-board.layout>
