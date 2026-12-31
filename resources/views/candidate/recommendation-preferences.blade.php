<x-employer.layout title="Job preferences">
    <div class="em-editor">
        <a class="em-link" href="{{ route('candidate.recommendations.index') }}">← Recommended jobs</a>
        <div class="em-heading">
            <div>
                <h1>Job preferences</h1>
                <p>Location, work arrangement and categories narrow your list. Automotive details help rank it. Your job alerts won’t change.</p>
            </div>
        </div>
        <form method="POST" action="{{ route('candidate.recommendations.update') }}">
            @csrf @method('PUT')
            <section class="em-card em-fields">
                <h2>Where you want to work</h2>
                <div class="em-pair">
                    <label>City, state or ZIP code
                        <input name="location" maxlength="100" placeholder="Anywhere in the US" value="{{ old('location', $preferences['location'] ?? '') }}">
                    </label>
                    <label>Search radius
                        <select name="radius">
                            @foreach (App\Support\JobLocation::DISTANCES as $miles)
                                <option value="{{ $miles }}" @selected((string) old('radius', $preferences['radius'] ?? App\Support\JobLocation::DEFAULT_MILES) === (string) $miles)>{{ $miles ? $miles.' miles' : 'Exact match' }}</option>
                            @endforeach
                        </select>
                    </label>
                </div>
                <label>Work arrangement
                    <select name="workplace">
                        <option value="">Any arrangement</option>
                        @foreach ($facets->options['workplace'] as $key => $label)
                            <option value="{{ $key }}" @selected(old('workplace', $preferences['workplace'] ?? '') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <small>For remote jobs, enter your state to include jobs available statewide.</small>
                </label>
            </section>
            <section class="em-card em-fields recommendation-categories">
                <div>
                    <h2>Job categories</h2>
                    <p>Choose up to 10 categories or leave all unchecked to include any role.</p>
                </div>
                @php($selected = session()->hasOldInput() ? (array) old('categories', []) : ($preferences['categories'] ?? []))
                <fieldset>
                    <legend class="sr-only">Job categories</legend>
                    <div class="em-states">
                        @foreach ($facets->options['category'] as $key => $name)
                            <label class="em-check">
                                <input type="checkbox" name="categories[]" value="{{ $key }}" @checked(in_array($key, $selected, true))>{{ $name }}
                            </label>
                        @endforeach
                    </div>
                </fieldset>
            </section>
            @include('candidate.automotive-preferences')
            <section class="em-card em-fields">
                <h2>Recent searches</h2>
                <label class="em-check">
                    <input type="checkbox" name="use_history" value="1" @checked(session()->hasOldInput() ? old('use_history') : ($preferences['use_history'] ?? false))>
                    Use my last three searches to recommend jobs
                </label>
                <p>Only searches you submit while signed in are saved. Turning this off clears them.</p>
            </section>
            <div class="em-row mb-6">
                <button class="em-btn primary">Save preferences</button>
                <a class="em-link" href="{{ route('candidate.recommendations.index') }}">Cancel</a>
            </div>
        </form>
        @if ($searches || $hidden)
            <section class="em-card em-fields">
                <h2>Manage activity</h2>
                @if ($searches)
                    <ul class="list-disc pl-5">
                        @foreach ($searches as $criteria)
                            <li>{{ App\Support\JobSearch::describe($criteria, $facets) }}</li>
                        @endforeach
                    </ul>
                    <form method="POST" action="{{ route('candidate.recommendations.clear-history') }}">
                        @csrf @method('DELETE')
                        <button class="em-btn">Clear recent searches</button>
                    </form>
                @endif
                @if ($hidden)
                    <form method="POST" action="{{ route('candidate.recommendations.restore') }}">
                        @csrf @method('DELETE')
                        <button class="em-btn">Restore hidden jobs ({{ $hidden }})</button>
                    </form>
                @endif
            </section>
        @endif
    </div>
</x-employer.layout>
