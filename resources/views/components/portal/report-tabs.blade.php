<nav {{ $attributes->class('em-tabs report-tabs') }} x-data>
    {{-- Use the same permission-filtered links in both layouts, with one visible copy per report. --}}
    {{ $slot }}
    <details @click.outside="$el.open = false"
             @keydown.escape="$el.open = false; $refs.toggle.focus({ preventScroll: true })"
             @focusout="if (!$el.contains($event.relatedTarget)) $el.open = false">
        <summary x-ref="toggle">
            <span>More<span class="max-sm:sr-only"> reports</span></span>
            <flux:icon.chevron-down class="size-4"/>
        </summary>
        <div class="report-options">{{ $slot }}</div>
    </details>
</nav>
