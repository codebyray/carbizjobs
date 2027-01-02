<dl class="analytics-metrics">
    @foreach ($metrics as [$icon, $label, $value, $detail])
        <div class="revenue-total">
            <dt><flux:icon :icon="$icon" class="size-5"/> {{ $label }}</dt>
            <dd><strong>{{ $value }}</strong></dd>
            <dd><small>{{ $detail }}</small></dd>
        </div>
    @endforeach
</dl>
