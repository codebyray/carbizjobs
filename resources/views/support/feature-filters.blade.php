<form class="em-card em-fields" method="GET" role="search">
    <div class="em-row items-end!">
        <label class="grow basis-52">Search requests
            <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Search by keyword" maxlength="120">
        </label>
        <label class="grow">Stage
            <select name="stage">
                <option value="">All stages</option>
                @foreach (\App\Models\FeatureIdea::STAGES as $key => $label)
                    <option value="{{ $key }}" @selected(($filters['stage'] ?? '') === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        @if ($staff)
            <label class="grow">Visibility
                <select name="visibility">
                    <option value="">All entries</option>
                    <option value="public" @selected(($filters['visibility'] ?? '') === 'public')>Public</option>
                    <option value="hidden" @selected(($filters['visibility'] ?? '') === 'hidden')>Hidden</option>
                </select>
            </label>
        @endif
        <label class="grow">Sort by
            <select name="sort">
                <option value="popular">Most votes</option>
                <option value="newest" @selected(($filters['sort'] ?? '') === 'newest')>Newest</option>
            </select>
        </label>
        <button class="em-btn primary" type="submit"><flux:icon.magnifying-glass class="size-4"/> Search</button>
        @if (array_filter($filters))
            <a class="em-btn" href="{{ route($staff ? 'admin.support.features' : 'features.index') }}">Clear</a>
        @endif
    </div>
</form>
