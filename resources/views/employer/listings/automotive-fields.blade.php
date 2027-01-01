@php
    use App\Support\AutomotiveDetails;

    $templateEditor = $listing instanceof \App\Models\JobTemplate;
    $fields = [...AutomotiveDetails::FIELDS, ...($templateEditor ? ['pay_basis'] : [])];
    $expanded = $errors->hasAny($fields) || collect($fields)->contains(fn ($field) => filled(old($field, $listing->$field)));
    $value = static function ($field) use ($listing) {
        $input = old($field, $listing->$field);
        if (is_array($input)) {
            return implode(', ', array_filter($input, 'is_string'));
        }

        return is_bool($input) ? (int) $input : $input;
    };
@endphp
<fieldset class="grid min-w-0 gap-3 rounded-xl border border-[var(--line)] p-4"
    x-data="{ program: @js($value('program_type') ?: '') }">
    <legend class="px-1 font-bold">Apprenticeships and trainee roles</legend>
    <label>Training program
        <select name="program_type" x-model="program">
            <option value="">Standard job</option>
            @foreach (AutomotiveDetails::PROGRAMS as $code => $label)
                <option value="{{ $code }}" @selected($value('program_type') === $code)>{{ $label }}</option>
            @endforeach
        </select>
        @error('program_type') <small role="alert" class="text-[var(--danger)]">{{ $message }}</small> @enderror
    </label>
    <div class="grid gap-3" x-show="program" x-cloak>
        <p class="text-sm">Candidates can find this job on the apprenticeships page. This selection does not certify a registered program.</p>
        <label>Program length in months (optional)
            <input type="number" min="1" max="120" name="program_months" :disabled="!program" value="{{ $value('program_months') }}" placeholder="12">
            @error('program_months') <small role="alert" class="text-[var(--danger)]">{{ $message }}</small> @enderror
        </label>
        <label>Advancement path (optional)
            <input name="advancement_path" maxlength="255" :disabled="!program" value="{{ $value('advancement_path') }}" placeholder="e.g. Move into a line technician role after completing shop rotations">
            @error('advancement_path') <small role="alert" class="text-[var(--danger)]">{{ $message }}</small> @enderror
        </label>
        <small>Use Automotive details below to specify experience, mentorship, paid training and allowances. Enter starting compensation in Pay when posting the job.</small>
    </div>
</fieldset>
<details class="min-w-0 rounded-xl border border-[var(--line)]" id="automotive-details" @if ($expanded) open @endif>
    <summary class="cursor-pointer rounded-xl bg-[var(--soft)] p-4 font-semibold text-[var(--blue)]">
        Automotive details <span class="text-sm font-normal">(optional)</span>
        <small class="font-normal">Qualifications, experience, shifts, guaranteed hours, paid training, mentorship and incentives</small>
    </summary>
    <div class="grid min-w-0 gap-5 p-4">
        <fieldset class="grid gap-4">
            <legend class="mb-2 font-bold">Qualifications and shop work</legend>
            <p class="text-sm">Separate multiple entries with commas. Enter up to 20 per field. Use required for essentials and preferred for extras. Quick Apply candidates can explain their experience. You decide who moves forward.</p>
            <div class="em-pair">
                @foreach ([
                    'ase_certifications' => ['Required ASE certifications', 'A5, A6, L1'],
                    'preferred_ase_certifications' => ['Preferred ASE certifications', 'A8, L3'],
                    'manufacturer_certifications' => ['Required manufacturer certifications', 'Ford Senior Master'],
                    'preferred_manufacturer_certifications' => ['Preferred manufacturer certifications', 'Toyota Master Technician'],
                    'required_skills' => ['Required skills', 'Reading wiring diagrams, Welding'],
                    'preferred_skills' => ['Preferred skills', 'Estimating, Spanish fluency'],
                    'required_specialties' => ['Required specialties', 'Diesel diagnostics'],
                    'preferred_specialties' => ['Preferred specialties', 'EV service'],
                    'required_equipment' => ['Required equipment experience', 'Scan tools, Two-post lift'],
                    'preferred_equipment' => ['Preferred equipment experience', 'ADAS calibration rack'],
                ] as $field => [$label, $example])
                    <label>{{ $label }}
                        <input name="{{ $field }}" value="{{ $value($field) }}" placeholder="{{ $example }}" maxlength="1638">
                        @error($field) <small role="alert" class="text-[var(--danger)]">{{ $message }}</small> @enderror
                    </label>
                @endforeach
            </div>
            <p class="text-sm">Describe the shop separately. These details won’t be treated as qualifications.</p>
            <div class="em-pair">
                @foreach ([
                    'vehicle_brands' => ['Vehicle brands', 'Ford, Lincoln'],
                    'specialties' => ['Shop specialties', 'Diagnostics, EV service'],
                ] as $field => [$label, $example])
                    <label>{{ $label }}
                        <input name="{{ $field }}" value="{{ $value($field) }}" placeholder="{{ $example }}" maxlength="1638">
                        @error($field) <small role="alert" class="text-[var(--danger)]">{{ $message }}</small> @enderror
                    </label>
                @endforeach
            </div>
        </fieldset>
        <fieldset class="grid gap-4">
            <legend class="mb-3 font-bold">Experience and schedule</legend>
            <div class="em-pair">
                <label>Minimum experience (years)
                    <input type="number" name="experience_years" min="0" max="60" value="{{ $value('experience_years') }}" placeholder="e.g. 2">
                    <small>Enter 0 if no experience is required.</small>
                    @error('experience_years') <small role="alert" class="text-[var(--danger)]">{{ $message }}</small> @enderror
                </label>
                <label>Guaranteed hours per week
                    <input type="number" name="guaranteed_hours" min="1" max="168" value="{{ $value('guaranteed_hours') }}" placeholder="e.g. 35">
                    @error('guaranteed_hours') <small role="alert" class="text-[var(--danger)]">{{ $message }}</small> @enderror
                </label>
                @foreach (['work_schedule' => ['Work schedule', AutomotiveDetails::SCHEDULES], 'weekends' => ['Weekend requirements', AutomotiveDetails::WEEKENDS]] as $field => [$label, $options])
                    <label>{{ $label }}
                        <select name="{{ $field }}">
                            <option value="">Not specified</option>
                            @foreach ($options as $code => $option)
                                <option value="{{ $code }}" @selected($value($field) === $code)>{{ $option }}</option>
                            @endforeach
                        </select>
                        @error($field) <small role="alert" class="text-[var(--danger)]">{{ $message }}</small> @enderror
                    </label>
                @endforeach
            </div>
            @if ($templateEditor)
                @include('employer.listings.pay-basis')
            @else
                <small>Choose flat rate or another pay basis in the Pay section.</small>
            @endif
        </fieldset>
        <fieldset>
            <legend class="mb-2 font-bold">Incentives and training</legend>
            <p class="mb-3 text-sm">Enter whole dollars. Leave unavailable or undecided amounts blank.</p>
            <div class="em-pair">
                @foreach (['tool_allowance' => 'Annual tool allowance ($)', 'uniform_allowance' => 'Annual uniform allowance ($)', 'sign_on_bonus' => 'Sign-on bonus ($)'] as $field => $label)
                    <label>{{ $label }}
                        <input name="{{ $field }}" type="number" min="1" max="9999999" value="{{ $value($field) }}">
                        @error($field) <small role="alert" class="text-[var(--danger)]">{{ $message }}</small> @enderror
                    </label>
                @endforeach
                @foreach (AutomotiveDetails::FLAGS as $field)
                    <label>{{ ucfirst(str_replace('_', ' ', $field)) }}
                        <select name="{{ $field }}">
                            <option value="">Not specified</option>
                            <option value="1" @selected((string) $value($field) === '1')>Yes</option>
                            <option value="0" @selected((string) $value($field) === '0')>No</option>
                        </select>
                        @error($field) <small role="alert" class="text-[var(--danger)]">{{ $message }}</small> @enderror
                    </label>
                @endforeach
            </div>
        </fieldset>
    </div>
</details>
