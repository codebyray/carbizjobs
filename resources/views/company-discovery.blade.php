@php
    use App\Support\EmployerDiscovery;
    use App\Support\WorkplaceProfile;

    $chips = $discovery->chips();
    $directory = route('companies.index');
@endphp
<details class="company-discovery">
    <summary>
        <flux:icon.adjustments-horizontal class="size-5"/>
        Advanced filters
        @if ($chips)<span class="job-count">{{ count($chips) }}</span>@endif
        <span class="discovery-hint">Verification, hiring ratings, specialties and workplace features</span>
        <flux:icon.chevron-down class="size-4"/>
    </summary>
    <div class="discovery-fields">
        <div class="discovery-columns">
            <fieldset>
                <legend>Trust and hiring experience</legend>
                <label class="discovery-check">
                    <input type="checkbox" form="company-search" name="verified" value="1" @checked(isset($filters['verified']))>
                    Only verified businesses
                </label>
                @foreach (['rating' => 'Overall hiring rating', 'interview' => 'Interview experience'] as $key => $label)
                    <label>{{ $label }}
                        <select form="company-search" name="{{ $key }}">
                            <option value="">Any rating</option>
                            @foreach (EmployerDiscovery::RATINGS as $value => $text)
                                <option value="{{ $value }}" @selected(($filters[$key] ?? '') === (string) $value)>{{ $text }}</option>
                            @endforeach
                        </select>
                    </label>
                @endforeach
            </fieldset>
            <fieldset>
                <legend>Current openings</legend>
                <p>These details must appear on the same job as your title and location.</p>
                @foreach (EmployerDiscovery::JOB_FIELDS as $key => $label)
                    <label>{{ $label }}
                        <input type="search" form="company-search" name="{{ $key }}" maxlength="80" value="{{ $filters[$key] ?? '' }}"
                            placeholder="{{ $key === 'specialty' ? 'Diesel, diagnostics or collision' : 'Ford, Honda or BMW' }}">
                    </label>
                @endforeach
            </fieldset>
            <fieldset>
                <legend>Shop facilities</legend>
                <label>Shop climate
                    <select name="climate" form="company-search">
                        <option value="">Any shop climate</option>
                        @foreach (WorkplaceProfile::CLIMATES as $key => $label)
                            <option value="{{ $key }}" @selected(($filters['climate'] ?? '') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <div class="discovery-counts">
                    @foreach (WorkplaceProfile::COUNTS as $key => $label)
                        <label>{{ $label }}
                            <select form="company-search" name="{{ $key }}">
                                <option value="">Any</option>
                                @foreach (EmployerDiscovery::MINIMUMS as $number)
                                    <option value="{{ $number }}" @selected(($filters[$key] ?? '') === (string) $number)>{{ $number }}+</option>
                                @endforeach
                            </select>
                        </label>
                    @endforeach
                </div>
            </fieldset>
        </div>
        <p class="discovery-note">One workplace must have all selected facilities and features. Check the matching site on the company card. Openings may be at other locations.</p>
        <div class="discovery-columns">
            @foreach (WorkplaceProfile::FEATURES as $group => $features)
                <fieldset>
                    <legend>{{ $group }}</legend>
                    @foreach ($features as $key => $label)
                        <label class="discovery-check">
                            <input type="checkbox" name="features[]" form="company-search" value="{{ $key }}" @checked(in_array($key, $filters['features'] ?? [], true))>
                            {{ $label }}
                        </label>
                    @endforeach
                </fieldset>
            @endforeach
        </div>
    </div>
    <div class="discovery-actions">
        <a class="board-clear" href="{{ route('companies.index', Arr::except($filters, array_keys($discovery->filters))) }}#results">Reset advanced filters</a>
        <button type="submit" class="board-button" form="company-search" formaction="{{ $directory }}#results">
            <flux:icon.funnel class="size-4"/> Apply filters
        </button>
    </div>
</details>
@if ($chips)
    <div class="discovery-chips" aria-label="Active filters" role="group">
        @foreach ($chips as $key => $text)
            <a href="{{ route('companies.index', Arr::except($filters, $key)) }}#results" aria-label="Remove filter {{ $text }}" rel="nofollow">
                {{ $text }} <flux:icon.x-mark class="size-4"/>
            </a>
        @endforeach
    </div>
@endif
