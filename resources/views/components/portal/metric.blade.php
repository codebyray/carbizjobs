@props(['icon', 'label', 'value', 'href', 'tone' => 'blue'])
<a href="{{ $href }}" class="portal-metric">
    <span class="metric-symbol {{ $tone }}"><flux:icon :icon="$icon" class="size-6"/></span>
    <span>{{ $label }}<strong>{{ number_format($value) }}</strong></span>
    <flux:icon.chevron-right class="ms-auto size-4 shrink-0"/>
</a>
