@php
    $answer = static function ($field) use ($preferences) {
        $value = old($field, $preferences[$field] ?? '');
        return is_array($value) ? implode(', ', array_filter($value, 'is_string')) : $value;
    };
@endphp
<section class="em-card em-fields">
    <div>
        <h2>Your automotive experience</h2>
        <p>Only you can see these answers and your matches. They stay separate from your profile and applications.</p>
    </div>
    <div class="em-pair">
        <label>Years of experience
            <input type="number" min="0" max="60" name="experience_years" value="{{ $answer('experience_years') }}" placeholder="e.g. 3">
            <small>Enter 0 if you’re starting out. Leave blank to skip.</small>
        </label>
        <label>Minimum guaranteed hours per week
            <input type="number" min="1" max="168" name="guaranteed_hours" value="{{ $answer('guaranteed_hours') }}" placeholder="e.g. 35">
            <small>Jobs guaranteeing at least this many hours rank higher.</small>
        </label>
    </div>
    <fieldset>
        <legend class="font-semibold">Certifications and shop experience</legend>
        @can('profile.own.view')
            <p class="mb-2 text-sm">Current entries enabled for matching in <a class="em-link" href="{{ route('candidate.certifications.index') }}">Certifications</a> are included automatically. Managed entries take precedence over duplicates here, even after expiration.</p>
        @endcan
        <p class="mb-3 text-sm">List any other certifications you hold. Separate entries with commas, up to 20 per field. Use the exact code or name from the listing.</p>
        <div class="em-pair">
            @foreach ([
                'ase_certifications' => ['ASE certifications', 'A5, A6, L1'],
                'manufacturer_certifications' => ['Manufacturer certifications', 'Ford Senior Master'],
                'vehicle_brands' => ['Vehicle brands', 'Ford, Lincoln'],
                'specialties' => ['Specialties', 'Brakes, Electrical diagnostics'],
            ] as $field => [$label, $example])
                <label>{{ $label }}
                    <input name="{{ $field }}" maxlength="1638" value="{{ $answer($field) }}" placeholder="{{ $example }}">
                    @error($field)<small role="alert" class="text-[var(--danger)]">{{ $message }}</small>@enderror
                </label>
            @endforeach
        </div>
    </fieldset>
</section>
<section class="em-card em-fields">
    <div>
        <h2>What you want in a job</h2>
        <p>Choose any options you like. Matches move up your list. You can still see other jobs and apply.</p>
    </div>
    @foreach (\App\Services\AutomotiveMatch::CHOICES as $field => $label)
        @php($checked = session()->hasOldInput() ? (array) old($field, []) : ($preferences[$field] ?? []))
        <fieldset>
            <legend class="font-semibold">{{ $label }}</legend>
            <div class="advanced-choices">
                @foreach ($facets->options[$field] as $value => $option)
                    <label class="em-check">
                        <input type="checkbox" name="{{ $field }}[]" value="{{ $value }}" @checked(in_array($value, $checked, true))>
                        {{ $option }}
                    </label>
                @endforeach
            </div>
        </fieldset>
    @endforeach
</section>
