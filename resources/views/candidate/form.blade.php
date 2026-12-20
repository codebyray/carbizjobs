<x-employer.layout :title="$alert->exists ? 'Edit job alert' : 'Create a job alert'">
    <div class="em-editor">
        <a class="em-link" href="{{ route('candidate.alerts.index') }}">← Job alerts</a>
        <div class="em-heading">
            <div>
                <h1>{{ $alert->exists ? 'Edit job alert' : 'Create a job alert' }}</h1>
                <p>Only new matches will be sent to {{ auth()->user()->email }}.</p>
            </div>
        </div>
        <form method="POST" action="{{ $alert->exists ? route('candidate.alerts.update',$alert) : route('candidate.alerts.store') }}">
            @csrf
            @if ($alert->exists) @method('PUT') @endif
            <section class="em-card em-fields">
                <div class="em-pair">
                    <label>Alert name
                        <input name="name" required maxlength="100" value="{{ old('name',$alert->name ?? $suggested) }}">
                    </label>
                    <label>Email frequency
                        <select name="frequency">
                            @foreach (['daily','weekly'] as $option)
                                <option value="{{ $option }}" @selected(old('frequency',$alert->frequency ?? 'weekly') === $option)>{{ ucfirst($option) }}</option>
                            @endforeach
                        </select>
                    </label>
                </div>
                <label>Job title, keyword or company
                    <input name="q" maxlength="100" placeholder="Service advisor" value="{{ old('q',$filters['q'] ?? '') }}">
                </label>
                <div class="em-pair">
                    <label>City, state or ZIP code
                        <input name="location" maxlength="100" placeholder="Anywhere in the US" value="{{ old('location',$filters['location'] ?? '') }}">
                    </label>
                    <label>Search radius
                        <select name="radius">
                            @foreach ($distances as $miles)
                                <option value="{{ $miles }}" @selected((string)old('radius',$filters['radius'] ?? App\Support\JobLocation::DEFAULT_MILES) === (string)$miles)>{{ $miles ? $miles.' miles' : 'Exact match' }}</option>
                            @endforeach
                        </select>
                    </label>
                </div>
            </section>
            <section class="em-card em-fields">
                <div><h2>Search filters</h2><p>Leave a filter blank to include all options.</p></div>
                <div class="em-pair">
                    @foreach (['category'=>'Job category','pay'=>'Pay','posted'=>'Date posted'] as $field=>$label)
                        <label>{{ $label }}
                            <select name="{{ $field }}">
                                <option value="">Any</option>
                                @foreach ($facets->options[$field] as $key=>$name)
                                    <option value="{{ $key }}" @selected((string)old($field,$filters[$field] ?? '') === (string)$key)>{{ $name }}</option>
                                @endforeach
                            </select>
                        </label>
                    @endforeach
                </div>
                @foreach (['department'=>'Departments','type'=>'Employment types','workplace'=>'Work arrangements','states'=>'States'] as $field=>$label)
                    @php($selected = session()->hasOldInput() ? (array)old($field,[]) : array_keys($facets->selected[$field]))
                    <details @if ($selected) open @endif>
                        <summary class="cursor-pointer font-semibold">{{ $label }}</summary>
                        <div class="em-states">
                            @foreach ($facets->options[$field] as $key=>$name)
                                <label class="em-check"><input type="checkbox" name="{{ $field }}[]" value="{{ $key }}" @checked(in_array($key,$selected,true))>{{ $name }}</label>
                            @endforeach
                        </div>
                    </details>
                @endforeach
            </section>
            <p>We’ll check for new jobs {{ $alert->exists && !$alert->is_enabled ? 'after you resume this alert' : 'on your chosen schedule' }}. You can pause emails at any time.</p>
            <div class="em-row">
                <button class="em-btn primary">{{ $alert->exists ? 'Save changes' : 'Create alert' }}</button>
                <a class="em-btn" href="{{ route('candidate.alerts.index') }}">Cancel</a>
            </div>
        </form>
    </div>
</x-employer.layout>
