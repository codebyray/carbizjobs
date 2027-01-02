@php
    use App\Support\WorkplaceProfile;
    $base = $perSite ? "'locations[' + index + '][workplace]'" : "'workplace'";
@endphp
<details class="facility-editor" @invalid.capture="$el.open = true"
    @if ($perSite)
        x-data="{ profile: site.workplace }" x-init="if (site.invalid) $el.open = true"
    @else
        x-data="{ profile: @js($main) }" @if ($errors->has('workplace.*')) open @endif
    @endif>
    <summary>
        <flux:icon.wrench-screwdriver class="size-5"/>
        {{ $perSite ? 'Workplace details for this location' : 'Main workplace details' }}
        <flux:icon.chevron-down class="size-4"/>
    </summary>
    <div class="facility-form">
        <div class="em-pair">
            @foreach (WorkplaceProfile::COUNTS as $key => $label)
                <label>{{ $label }}
                    <input type="number" min="0" max="9999" inputmode="numeric" :name="{{ $base }} + '[{{ $key }}]'" x-model="profile.{{ $key }}">
                </label>
            @endforeach
        </div>
        <label>Shop climate
            <select :name="{{ $base }} + '[climate]'" x-model="profile.climate">
                <option value="">Leave unspecified</option>
                @foreach (WorkplaceProfile::CLIMATES as $key => $label)
                    <option value="{{ $key }}">{{ $label }}</option>
                @endforeach
            </select>
        </label>
        @foreach (WorkplaceProfile::FEATURES as $group => $options)
            <div role="group" aria-label="{{ $group }}">
                <strong>{{ $group }}</strong>
                <div class="facility-options">
                    @foreach ($options as $key => $label)
                        <label class="em-check">
                            <input type="checkbox" :name="{{ $base }} + '[features][]'" x-model="profile.features" value="{{ $key }}">
                            {{ $label }}
                        </label>
                    @endforeach
                </div>
            </div>
        @endforeach
        @foreach (WorkplaceProfile::NOTES as $key => $label)
            <label>{{ $label }}
                <textarea rows="2" maxlength="300" :name="{{ $base }} + '[{{ $key }}]'" x-model="profile.{{ $key }}"
                    placeholder="{{ $loop->first ? 'List diagnostic systems or specialty tools.' : 'Describe courses or exam fees you cover.' }}"></textarea>
            </label>
        @endforeach
    </div>
</details>
