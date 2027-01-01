@php
    use App\Actions\SearchCandidates;
    $earlyFilters = array_intersect_key($filters, SearchCandidates::EARLY + SearchCandidates::MONTHS);
@endphp
<details class="min-w-0 rounded-xl border border-[var(--line)] p-4" @if ($earlyFilters || $errors->hasAny(array_keys(SearchCandidates::EARLY + SearchCandidates::MONTHS))) open @endif>
    <summary class="cursor-pointer font-semibold">Students &amp; early careers @if ($earlyFilters)({{ count($earlyFilters) }})@endif</summary>
    <div class="mt-4 grid min-w-0 gap-4 {{ ($wide ?? false) ? 'md:grid-cols-3' : '' }}">
        @foreach (SearchCandidates::EARLY as $field => [$label, $options])
            <label>{{ $label }}
                <select name="{{ $field }}">
                    <option value="">Any</option>
                    @foreach ($options as $key => $name)
                        <option value="{{ $key }}" @selected(($filters[$field] ?? '') === $key)>{{ $name }}</option>
                    @endforeach
                </select>
            </label>
        @endforeach
        @foreach (SearchCandidates::MONTHS as $field => $label)
            <label>{{ $label }}
                <input type="month" name="{{ $field }}" min="1900-01" max="2099-12" placeholder="YYYY-MM" value="{{ $filters[$field] ?? '' }}">
            </label>
        @endforeach
    </div>
    <p class="mt-3 text-sm">Dates include the selected month. Only candidates who shared a matching date are included.</p>
</details>
