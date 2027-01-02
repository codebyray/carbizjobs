@props(['company'])
@php($key = (string) $company->id)
<button type="button" class="compare-toggle solid-secondary company-compare" data-compare-company="{{ $key }}"
    aria-label="Compare {{ $company->name }}" x-data x-cloak
    :disabled="$store.comparison.busy" :aria-pressed="$store.comparison.has('{{ $key }}')"
    @click="$store.comparison.change($store.comparison.has('{{ $key }}') ? 'remove' : 'add', '{{ $key }}')">
    <flux:icon.scale class="size-4"/>
    <span x-text="$store.comparison.has('{{ $key }}') ? 'Selected' : 'Compare'">Compare</span>
</button>
