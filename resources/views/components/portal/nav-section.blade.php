@props(['label', 'icon', 'expanded' => false])

@if ($slot->hasActualContent())
    <details class="portal-nav-section" @if ($expanded) open @endif>
        <summary>
            <flux:icon :icon="$icon" />
            {{ $label }}
            <flux:icon.chevron-down class="portal-nav-chevron" />
        </summary>
        <div class="portal-nav-links">
            {{ $slot }}
        </div>
    </details>
@endif
