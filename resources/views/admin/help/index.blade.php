@php
    use App\Models\HelpArticle;
@endphp
<x-employer.layout title="Help Center">
    <div class="em-heading">
        <div>
            <h1>Help Center</h1>
            <p>Manage public guides and frequently asked questions.</p>
        </div>
        <div class="em-row">
            <a class="em-btn" href="{{ route('help.index') }}">Public Help Center <flux:icon.arrow-up-right class="size-4"/></a>
            @if ($categories->isNotEmpty())
                <a class="em-btn primary" href="{{ route('admin.help.create') }}"><flux:icon.plus class="size-4"/> New article</a>
            @endif
        </div>
    </div>
    <div class="help-admin">
        <section class="portal-section">
            <header class="portal-section-title">
                <h2><flux:icon.document-text class="size-5"/> Articles</h2>
                <span class="platform-context">{{ $articles->total() }} {{ Str::plural('result', $articles->total()) }}</span>
            </header>
            <form method="GET" class="portal-filter" role="search">
                <label><flux:icon.magnifying-glass class="size-4"/>
                    <input type="search" name="q" aria-label="Search articles" placeholder="Search articles" value="{{ $filters['q'] ?? '' }}" maxlength="120">
                </label>
                <select name="status" aria-label="Filter by status">
                    <option value="">All statuses</option>
                    @foreach (HelpArticle::STATUSES as $status => $label)
                        <option value="{{ $status }}" @selected(($filters['status'] ?? '') === $status)>{{ $label }}</option>
                    @endforeach
                </select>
                <select name="category" aria-label="Filter by category">
                    <option value="">All categories</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category->id }}" @selected(($filters['category'] ?? '') == $category->id)>{{ $category->name }}</option>
                    @endforeach
                </select>
                <button class="em-btn primary" type="submit">Filter</button>
                @if (array_filter($filters))<a class="em-link" href="{{ route('admin.help.index') }}">Clear</a>@endif
            </form>
            @forelse ($articles as $article)
                <a class="help-admin-row" href="{{ route('admin.help.edit', $article) }}">
                    <div>
                        <strong>{{ $article->title }}</strong>
                        <small>{{ $article->category->name }} · {{ HelpArticle::AUDIENCES[$article->audience] }} {{ $article->is_faq ? '· FAQ' : '' }} · {{ number_format($article->views) }} views</small>
                        @if ($article->helpful_count || $article->unhelpful_count)
                            <small class="help-vote-counts">
                                <flux:icon.hand-thumb-up class="size-4"/> {{ number_format($article->helpful_count) }} helpful
                                <flux:icon.hand-thumb-down class="size-4"/> {{ number_format($article->unhelpful_count) }} not helpful
                            </small>
                        @endif
                    </div>
                    <span class="em-badge {{ $article->status === 'published' ? 'active' : 'pending' }}">{{ HelpArticle::STATUSES[$article->status] }}</span>
                    <flux:icon.pencil-square class="size-4"/>
                </a>
            @empty
                <p class="p-6">{{ $categories->isEmpty() ? 'Create a category to start writing articles.' : 'No articles found.' }}</p>
            @endforelse
            @if ($articles->hasPages())<div class="p-4">{{ $articles->links() }}</div>@endif
        </section>
        <section class="portal-section">
            <header class="portal-section-title">
                <h2><flux:icon.book-open class="size-5"/> Categories</h2>
                <a class="em-link" href="{{ route('admin.help.categories.create') }}"><flux:icon.plus class="size-4"/> Add category</a>
            </header>
            @foreach ($categories as $category)
                <a class="help-admin-row" href="{{ route('admin.help.categories.edit', $category) }}">
                    <flux:icon :icon="$category->icon" class="size-5"/>
                    <div><strong>{{ $category->name }}</strong><small>{{ $category->published_articles_count }} of {{ $category->articles_count }} published</small></div>
                    <flux:icon.pencil-square class="size-4"/>
                </a>
            @endforeach
            <p class="access-footnote">Only categories with published articles appear on the public site.</p>
        </section>
    </div>
</x-employer.layout>
