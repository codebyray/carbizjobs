@props(['used' => 1, 'expanding' => false])
@php
    $limit = \App\Services\ListingLocations::LIMIT;
    $initial = collect((array) old('additional_zip_codes', []))->take($limit - $used)
        ->map(fn ($code) => is_string($code) ? $code : '')->values()->all();
@endphp
<div x-ref="locationRows" x-data="additionalLocations(@js($initial), {{ $limit - $used }}, @js($expanding))" class="grid gap-4">
    <template x-for="(row, index) in rows" :key="row.id">
        <div class="grid gap-3 rounded-xl border border-[var(--line)] bg-[var(--soft)] p-4" x-data="zipLookup(@js(url('/locations')), row.initial)">
            <div class="flex items-center justify-between gap-2">
                <strong x-text="'Location ' + ({{ $used + 1 }} + index)"></strong>
                <button type="button" class="em-btn compact danger" x-show="rows.length > minimum"
                        :aria-label="'Remove location ' + ({{ $used + 1 }} + index)" @click="remove(index)">
                    <flux:icon.trash class="size-4"/> Remove
                </button>
            </div>
            <div class="em-pair">
                <label>ZIP code
                    <input type="text" name="additional_zip_codes[]" :aria-label="'ZIP code for location ' + ({{ $used + 1 }} + index)"
                           x-model="zip" @input.debounce.250ms="lookup()"
                           inputmode="numeric" autocomplete="off" pattern="[0-9]{5}" maxlength="5" required placeholder="98101">
                </label>
                <div>
                    <span class="em-label">City and state</span>
                    <output aria-live="polite" x-text="place || 'Enter a U.S. ZIP code'"></output>
                </div>
            </div>
        </div>
    </template>
    <div class="flex flex-wrap items-center gap-3">
        <button type="button" class="em-btn compact" x-ref="add" x-show="rows.length < capacity" @click="add()">
            <flux:icon.plus class="size-4"/> Add another location
        </button>
        <span class="text-sm font-semibold text-[var(--secondary)]" aria-live="polite"
              x-text="({{ $used }} + rows.length) + ' of {{ $limit }} locations'"></span>
    </div>
    @if ($expanding)
        <button type="submit" class="em-btn primary">
            <flux:icon.map-pin class="size-4"/>
            <span x-text="rows.length === 1 ? 'Create location draft' : 'Create ' + rows.length + ' location drafts'"></span>
        </button>
    @else
        <p class="text-sm">Hiring in several cities? Use one ZIP per city and state. Each location gets its own draft with the same pay and application details. You can edit each before submitting.</p>
    @endif
</div>
