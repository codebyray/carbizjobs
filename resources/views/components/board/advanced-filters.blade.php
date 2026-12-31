@props(['facets'])
@php($count = array_sum(array_map('count', $facets->advanced())))
<div class="advanced-search" x-data="advancedFilters" wire:key="advanced-search">
    <button type="button" class="advanced-trigger solid-secondary" aria-haspopup="dialog" aria-controls="advanced-filters" @click="openFilters()">
        <flux:icon.adjustments-horizontal class="size-4"/> More filters
        @if ($count)<span>{{ $count }}<span class="sr-only"> applied</span></span>@endif
    </button>
    <dialog class="advanced-dialog" id="advanced-filters" x-ref="advanced" aria-labelledby="advanced-title" @click.self="$el.close()" wire:ignore>
        <form x-ref="options" @submit.prevent="applyFilters(); if (showFilters) { showFilters = false; $nextTick(() => $refs.results.scrollIntoView({block: 'start'})) }">
            <header>
                <h2 id="advanced-title">Advanced filters</h2>
                <button type="button" aria-label="Close advanced filters" class="dismiss" @click="$refs.advanced.close()"><flux:icon.x-mark class="size-4"/></button>
            </header>
            <div class="advanced-body">
                <p>Only jobs that list your selections will match. Use keywords for a specific certification, vehicle brand or specialty.</p>
                <x-board.advanced-fields :facets="$facets"/>
            </div>
            <footer class="filter-actions">
                <button type="button" @click="setFields(true)">Reset</button>
                <button type="button" data-cancel @click="$refs.advanced.close()">Cancel</button>
                <button type="submit" class="board-button">Apply filters</button>
            </footer>
        </form>
    </dialog>
</div>
