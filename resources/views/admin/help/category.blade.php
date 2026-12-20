<x-employer.layout :title="$category ? 'Edit category' : 'New category'">
    <a class="em-link" href="{{ route('admin.help.index') }}">← Help Center</a>
    <div class="em-heading"><h1>{{ $category ? 'Edit category' : 'New category' }}</h1></div>
    <form class="portal-section em-fields help-editor" method="POST" data-confirm="Save this Help Center category and its display settings."
        action="{{ $category ? route('admin.help.categories.update', $category) : route('admin.help.categories.store') }}">
        @csrf
        @if ($category)
            @method('PUT')
            <input type="hidden" name="revision" value="{{ old('revision', $category->revision) }}">
        @endif
        <label>Category name<input name="name" required maxlength="80" value="{{ old('name', $category?->name) }}"></label>
        @unless ($category)
            <label>URL slug (optional)<input name="slug" maxlength="120" placeholder="Generated from the name" value="{{ old('slug') }}"><small>The URL stays fixed after creation.</small></label>
        @endunless
        <label>Short description<textarea name="description" required rows="3" maxlength="255">{{ old('description', $category?->description) }}</textarea></label>
        <div class="em-pair">
            <label>Icon<select name="icon">
                @foreach (\App\Models\HelpCategory::ICONS as $icon => $label)
                    <option value="{{ $icon }}" @selected(old('icon', $category?->icon ?? 'book-open') === $icon)>{{ $label }}</option>
                @endforeach
            </select></label>
            <label>Display order<input type="number" name="position" min="0" max="9999" required value="{{ old('position', $category?->position ?? 10) }}"><small>Lower numbers appear first.</small></label>
        </div>
        <div class="em-row"><button class="em-btn primary" type="submit">Save category</button><a class="em-btn" href="{{ route('admin.help.index') }}">Cancel</a></div>
    </form>
</x-employer.layout>
