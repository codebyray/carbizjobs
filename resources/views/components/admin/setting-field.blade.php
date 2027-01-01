@props(['name', 'label', 'options', 'type' => 'number', 'unit' => null, 'compact' => false])
@php
    $saved = $unit === 'USD' ? number_format($options[str_replace('_price', '_cents', $name)] / 100, 2, '.', '') : $options[$name];
@endphp
<label>
    <span @class(['sr-only' => $compact])>{{ $label }}</span>
    <span class="settings-input">
        @if ($unit === 'USD')<span aria-hidden="true">$</span>@endif
        <input type="{{ $type }}" name="{{ $name }}" value="{{ old($name, $saved) }}" data-label="{{ $label }}" data-saved="{{ $saved }}"
            @required($type === 'number') @error($name) aria-invalid="true" @enderror {{ $attributes }}>
        @if ($unit === 'days')<span>days</span>@endif
    </span>
    @error($name)<span class="settings-error">{{ $message }}</span>@enderror
</label>
