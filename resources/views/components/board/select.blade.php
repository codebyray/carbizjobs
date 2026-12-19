@props(['field', 'label', 'options', 'icon'])
<label class="filter-select" :class="{ chosen: $wire.{{ $field }} !== '' }">
    <flux:icon :name="$icon" class="size-[18px]"/>
    <select aria-label="{{ $label }}" wire:model.live="{{ $field }}">
        <option value="">{{ $label }}</option>
        @foreach ($options as $value => $name)
            <option value="{{ $value }}">{{ $name }}</option>
        @endforeach
    </select>
    <flux:icon.chevron-down class="size-4"/>
</label>
