@props(['field', 'label', 'facets', 'sidebar' => false])
@php
    $multiple = in_array($field, \App\Support\JobFacets::MULTI, true);
    $inline = $sidebar && $multiple && $field !== 'states';
    $empty = ['states' => 'All states', 'category' => 'All categories', 'pay' => 'Any pay', 'posted' => 'Any time'];
    $selected = $facets->selected[$field];
    $searchable = in_array($field, ['states', 'category'], true);
@endphp
<div class="filter-group {{ $inline ? 'inline-group' : '' }}" wire:key="group-{{ $field }}"
    x-data="filterGroup('{{ $field }}', @js($multiple), @js($inline))"
    @click.outside="open = false" @keydown.escape="close()" @focusout="if ($event.relatedTarget && !$el.contains($event.relatedTarget)) open = false">
    @if ($sidebar)
        <div class="filter-group-title">
            <strong>{{ $label }}</strong>
            @if ($selected)
                <button type="button" class="board-clear" @click="clearGroup()" aria-label="Clear {{ $label }}">Clear</button>
            @endif
        </div>
    @endif
    @unless ($inline)
        <button type="button" @class(['filter-trigger', 'chosen' => $selected]) x-ref="trigger" @click="toggle()"
            :aria-expanded="open" aria-controls="choices-{{ $field }}">
            <span>{{ $sidebar ? (count($selected) ? implode(', ', $selected) : $empty[$field]) : $label }}</span>
            @if (!$sidebar && $selected)<b>{{ count($selected) }}</b>@endif
            <flux:icon.chevron-down class="size-4"/>
        </button>
    @endunless
    <div x-ref="choices" id="choices-{{ $field }}" class="{{ $inline ? 'inline-options' : 'filter-menu' }}"
        @unless ($inline) x-cloak x-show="open" @endunless>
        @if ($searchable)
            <div class="choice-search">
                <input x-model="query" type="search" placeholder="Search {{ $field === 'states' ? 'states' : 'categories' }}" aria-label="Search {{ strtolower($label) }}">
            </div>
        @endif
        <fieldset class="filter-choices">
            <legend class="sr-only">{{ $label }}</legend>
            @foreach ($facets->options[$field] as $value => $name)
                <label wire:key="option-{{ $field }}-{{ $value }}"
                    @if ($searchable) x-show="$el.textContent.toLowerCase().includes(query.toLowerCase()) || $el.dataset.code.startsWith(query.toLowerCase())" data-code="{{ strtolower($value) }}" @endif>
                    <input type="{{ $multiple ? 'checkbox' : 'radio' }}" name="filters-{{ $field }}" value="{{ $value }}"
                        :checked="checked($el.value)" @change="choose($el.value)">
                    <span>{{ $name }}</span>
                    @if ($multiple)
                        <small>({{ $facets->counts[$field][$value] }})</small>
                    @endif
                </label>
            @endforeach
        </fieldset>
        @unless ($inline)
            <div class="filter-actions">
                <button type="button" @click="draft = []">Clear</button>
                <button type="button" @click="close()">Cancel</button>
                <button class="board-button" type="button" @click="apply()">Apply</button>
            </div>
        @endunless
    </div>
</div>
