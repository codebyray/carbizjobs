@props(['job', 'kind'])
@php($key = $kind.'-'.$job->id)
<button type="button" aria-label="Compare {{ $job->title }}" x-data data-compare="{{ $key }}" {{ $attributes->class(['compare-toggle', 'solid-secondary']) }}
    :disabled="$store.comparison.busy" :aria-pressed="$store.comparison.has('{{ $key }}')"
    @click="$store.comparison.change($store.comparison.has('{{ $key }}') ? 'remove' : 'add', '{{ $key }}')">
    <flux:icon.scale class="size-4"/>
    <span x-text="$store.comparison.has('{{ $key }}') ? 'Selected' : 'Compare'">Compare</span>
</button>
