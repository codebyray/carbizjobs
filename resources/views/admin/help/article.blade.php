@php
    use App\Models\HelpArticle;
@endphp
<x-employer.layout :title="$article ? 'Edit article' : 'New article'">
    <a class="em-link" href="{{ route('admin.help.index') }}">← Help Center</a>
    <div class="em-heading">
        <div>
            <h1>{{ $article ? 'Edit article' : 'New article' }}</h1>
            <p>Save a draft to preview it privately. Only published articles appear in the Help Center.</p>
        </div>
        @if ($article?->status === 'published')
            <a class="em-btn" href="{{ $article->publicUrl() }}">View live article <flux:icon.arrow-up-right class="size-4"/></a>
        @endif
    </div>
    @if ($categories->isEmpty())
        <a class="em-btn primary" href="{{ route('admin.help.categories.create') }}">Create your first category</a>
    @else
        <form method="POST" class="help-admin" action="{{ $article ? route('admin.help.update', $article) : route('admin.help.store') }}"
            x-data="{ status: @js(old('status', $article?->status ?? 'draft')) }"
            data-confirm="Save this article?" :data-confirm="status === 'published' ? 'This version will be visible to everyone immediately.' : 'This article will be hidden from the public Help Center.'">
            @csrf
            @if ($article)
                @method('PUT')
                <input type="hidden" name="revision" value="{{ old('revision', $article->revision) }}">
            @endif
            <section class="portal-section em-fields">
                <label>Article title<input name="title" maxlength="150" required value="{{ old('title', $article?->title) }}"></label>
                @unless ($article)
                    <label>URL slug (optional)<input name="slug" maxlength="120" placeholder="Generated from the title" value="{{ old('slug') }}"><small>Use lowercase letters, numbers and hyphens. The URL stays fixed after creation.</small></label>
                @endunless
                <label>Short answer<textarea name="summary" rows="3" maxlength="255" required>{{ old('summary', $article?->summary) }}</textarea>
                    <small>Shown in search results and FAQ answers.</small>
                </label>
                <label>Article body<textarea name="body" rows="15" maxlength="15000" required>{{ old('body', $article?->body) }}</textarea>
                    <small>Use Markdown for ## headings, **bold text**, numbered steps and [links](https://example.com). Raw HTML is removed.</small>
                </label>
            </section>
            <section class="portal-section">
                <header class="portal-section-title"><h2><flux:icon.document-text class="size-5"/> Publishing</h2></header>
                <div class="em-fields">
                    <label>Category<select name="help_category_id" required>
                        @foreach ($categories as $category)
                            <option value="{{ $category->id }}" @selected(old('help_category_id', $article?->help_category_id) == $category->id)>{{ $category->name }}</option>
                        @endforeach
                    </select></label>
                    <label>Audience<select name="audience">
                        @foreach (HelpArticle::AUDIENCES as $key => $label)
                            <option value="{{ $key }}" @selected(old('audience', $article?->audience ?? 'everyone') === $key)>{{ $label }}</option>
                        @endforeach
                    </select></label>
                    <input type="hidden" name="is_faq" value="0">
                    <label class="em-check"><input type="checkbox" name="is_faq" value="1" @checked(old('is_faq', $article?->is_faq))> Show in frequently asked questions</label>
                    <label>Status<select name="status" x-model="status">
                        @foreach (HelpArticle::STATUSES as $key => $label)
                            <option value="{{ $key }}" @selected(old('status', $article?->status ?? 'draft') === $key)>{{ $label }}</option>
                        @endforeach
                    </select></label>
                    <button type="submit" class="em-btn primary" x-text="status === 'published' ? 'Publish article' : (status === 'archived' ? 'Archive article' : 'Save draft')">Save article</button>
                    <a class="em-btn" href="{{ route('admin.help.index') }}">Cancel</a>
                </div>
            </section>
        </form>
        @if ($article)
            <details class="portal-section help-preview mt-5" @if ($article->status === 'draft') open @endif>
                <summary>Preview saved version · {{ HelpArticle::STATUSES[$article->status] }}</summary>
                <article class="help-prose">
                    <h2>{{ $article->title }}</h2>
                    <p>{{ $article->summary }}</p>
                    {!! $article->content() !!}
                </article>
            </details>
        @endif
    @endif
</x-employer.layout>
