<x-employer.layout :title="$alert->exists ? 'Edit job alert' : 'Create a job alert'">
    <div class="em-editor">
        <a class="em-link" href="{{ route('candidate.alerts.index') }}">← Job alerts</a>
        <div class="em-heading">
            <div>
                <h1>{{ $alert->exists ? 'Edit job alert' : 'Create a job alert' }}</h1>
                @include('candidate.delivery')
            </div>
        </div>
        <form x-data="alertPreview(@js(route('candidate.alerts.preview')))" @input="changed($event)" method="POST" action="{{ $alert->exists ? route('candidate.alerts.update',$alert) : route('candidate.alerts.store') }}">
            @csrf
            @if ($alert->exists) @method('PUT') @endif
            <section class="em-card em-fields">
                <label>Alert name
                    <input name="name" required maxlength="100" value="{{ old('name',$alert->name ?? $suggested) }}">
                </label>
                @php($campus = old('campus', $filters['campus'] ?? ''))
                @if ($campuses || $campus)
                    <label>School or program
                        <select name="campus">
                            <option value="">All jobs</option>
                            @if ($campus && (! is_string($campus) || ! isset($campuses[$campus])))
                                <option value="unavailable" selected>School or program unavailable · choose another</option>
                            @endif
                            @foreach ($campuses as $key => $label)
                                <option value="{{ $key }}" @selected($campus === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                        <small>Limit alerts to jobs a verified school features. Your subscription stays private.</small>
                    </label>
                @endif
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
                                <option value="{{ $miles }}" @selected((string)old('radius',$filters['radius'] ?? App\Support\JobLocation::DEFAULT_MILES) === (string)$miles)>{{ \App\Support\JobLocation::radiusLabel($miles, 'Exact match') }}</option>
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
            <details class="em-card alert-advanced" @if (array_filter($facets->advanced()) || session()->hasOldInput()) open @endif>
                <summary>Advanced filters</summary>
                <p>Only jobs with matching details qualify. Leave these fields blank to include jobs with missing information.</p>
                <x-board.advanced-fields :facets="$facets" alert/>
            </details>
            <section class="em-card em-fields">
                <div class="em-row">
                    <flux:icon.bell class="size-5 text-[var(--action)]"/>
                    <h2>Delivery schedule</h2>
                </div>
                @include('candidate.alert-schedule', ['following' => false])
                @if ($alert->exists && !$alert->is_enabled)
                    <p>This alert is paused. Resume it when you’re ready to receive updates.</p>
                @endif
            </section>
            <div class="em-row alert-preview">
                <flux:icon.magnifying-glass class="size-5"/>
                <div class="em-main">
                    <strong role="status" x-text="status">Current matches</strong>
                    <p>Only new matches trigger alerts. {{ \App\Support\DemoEnvironment::enabled() ? 'Direct sample jobs are included for testing. Live searches are excluded.' : 'Sample listings and live searches are excluded.' }}</p>
                </div>
                <button type="button" class="em-btn compact" x-show="retry" x-cloak @click="preview()">Retry preview</button>
            </div>
            <div class="em-row">
                <button class="em-btn primary">{{ $alert->exists ? 'Save changes' : 'Create alert' }}</button>
                <a class="em-btn" href="{{ route('candidate.alerts.index') }}">Cancel</a>
            </div>
        </form>
    </div>
</x-employer.layout>
