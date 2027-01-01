@props(['name', 'options'])
@php($label = \App\Models\PlatformSetting::SWITCHES[$name])
<label class="settings-switch">
    <span>{{ $label }}</span>
    <input type="hidden" name="{{ $name }}" value="0">
    <input type="checkbox" role="switch" name="{{ $name }}" value="1" @checked(old($name, $options[$name]))
        data-saved="{{ (int) $options[$name] }}" data-label="{{ $label }}">
</label>
@error($name)<span class="settings-error">{{ $message }}</span>@enderror
