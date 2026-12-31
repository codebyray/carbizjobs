@php
    $items = \App\Services\JobComparison::choices(\App\Services\JobComparison::listings(session('comparison.jobs', [])));
@endphp
<div class="comparison-space" data-comparison-page x-data x-init="$store.comparison.items = @js($items)"
    x-cloak x-show="$store.comparison.items.length">
    <aside class="compare-tray" aria-label="Selected jobs">
        <span class="compare-count" aria-live="polite">
            <flux:icon.scale class="size-5"/>
            <span x-text="$store.comparison.items.length + ' of 3'"></span>
        </span>
        <div class="compare-items">
            <template x-for="item in $store.comparison.items" :key="item.key">
                <button type="button" :disabled="$store.comparison.busy" :aria-label="'Remove ' + item.title + ' from comparison'"
                    :title="item.title + ' · ' + item.place" @click="$store.comparison.change('remove', item.key)">
                    <span><b x-text="item.title"></b><small x-text="item.place"></small></span>
                    <flux:icon.x-mark class="size-4"/>
                </button>
            </template>
        </div>
        <button type="button" class="solid-secondary compare-clear" @click="$store.comparison.change('clear')" :disabled="$store.comparison.busy">Clear</button>
        <a class="board-button" href="{{ route('jobs.compare') }}" @click="if ($store.comparison.busy) $event.preventDefault()">
            <span x-text="$store.comparison.items.length > 1 ? 'Compare jobs' : 'View selection'"></span>
            <flux:icon.arrow-right class="size-4"/>
        </a>
    </aside>
</div>
