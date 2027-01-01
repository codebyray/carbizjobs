@props(['facets', 'alert' => false])
<div class="advanced-groups">
    @if (! $alert && $facets->selected['campus'])
        <label>School or program
            <select name="campus">
                <option value="">All jobs</option>
                @foreach ($facets->selected['campus'] as $key => $name)
                    <option value="{{ $key }}" selected>{{ $name }}</option>
                @endforeach
            </select>
        </label>
    @endif
    <div class="advanced-limits">
        @foreach (['experience' => 'Experience required', 'hours' => 'Guaranteed hours per week'] as $field => $label)
            @php($current = $alert && session()->hasOldInput() ? old($field) : array_key_first($facets->selected[$field]))
            <label>{{ $label }}
                <select name="{{ $field }}">
                    <option value="">Any</option>
                    @foreach ($facets->options[$field] as $code => $name)
                        <option value="{{ $code }}" @selected(is_scalar($current) && (string) $current === (string) $code)>{{ $name }}</option>
                    @endforeach
                </select>
            </label>
        @endforeach
    </div>
    @foreach ([
        'program' => 'Training program',
        'certifications' => 'Required certifications',
        'compensation' => 'Pay structure',
        'schedule' => 'Work schedule',
        'weekends' => 'Weekends',
        'benefits' => 'Benefits and incentives',
    ] as $field => $label)
        @php($checked = $alert && session()->hasOldInput() ? (array) old($field, []) : array_keys($facets->selected[$field]))
        <fieldset>
            <legend>{{ $label }} <span>{{ in_array($field, ['certifications', 'benefits']) ? 'Match all selected' : 'Match any selected' }}</span></legend>
            <div class="advanced-choices">
                @foreach ($facets->options[$field] as $code => $name)
                    <label>
                        <input type="checkbox" name="{{ $field }}[]" value="{{ $code }}" @checked(in_array($code, $checked, true))>
                        {{ $name }}
                    </label>
                @endforeach
            </div>
        </fieldset>
    @endforeach
</div>
