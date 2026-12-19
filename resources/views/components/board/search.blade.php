@props(['distances', 'radius', 'sidebar' => false])
<form role="search" wire:submit="search" @class(['board-search', 'sidebar-search' => $sidebar])
    @submit="showFilters = false; $nextTick(() => $refs.results.scrollIntoView({ behavior: 'smooth' }))">
    <label>
        <flux:icon.magnifying-glass/>
        <input aria-label="Job title, keyword or company" type="search" wire:model="keywords" maxlength="100"
            placeholder="{{ $sidebar ? 'Title, keyword, company' : 'Job title, keyword, or company' }}">
    </label>
    <div class="location-picker" x-data="locationPicker" @click.outside="dismiss()" @focusout="dismiss()">
        <label>
            <flux:icon.map-pin/>
            <input aria-label="City, state or ZIP code" type="search" wire:model="location" maxlength="100" placeholder="City, state or ZIP code"
                role="combobox" aria-autocomplete="list" autocomplete="off" aria-controls="locations" :aria-expanded="items.length > 0"
                :aria-activedescendant="index >= 0 ? 'place-' + index : null" x-ref="input"
                @input="lookup($el.value)" @keydown.down.prevent="step(1)" @keydown.up.prevent="step(-1)"
                @keydown.escape="dismiss()" @keydown.enter="if (index >= 0) { $event.preventDefault(); select(items[index]) } else dismiss()">
        </label>
        <ul id="locations" x-cloak x-show="items.length" role="listbox" aria-label="Suggested locations" class="location-list">
            <template x-for="(item, i) in items" :key="item.value">
                <li role="option" :id="'place-' + i" :aria-selected="index === i" x-text="item.label"
                    @mousedown.prevent @click="select(item)" @mouseenter="index = i"></li>
            </template>
        </ul>
    </div>
    <label class="search-radius">
        <select wire:model.live="radius" aria-label="Search radius" title="Distance from a city or ZIP code">
            @foreach ($distances as $miles)
                <option value="{{ $miles }}" @selected((string) $miles === $radius)>{{ $miles ? $miles.' miles' : 'Exact' }}</option>
            @endforeach
        </select>
        <flux:icon.chevron-down />
    </label>
    <button class="board-button" type="submit">Search jobs</button>
</form>
