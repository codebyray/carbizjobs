@props(['area'])
<label class="board-sort">
    Sort by
    <select wire:model.live="sort" aria-label="Sort by">
        <option value="newest">Newest</option>
        <option value="oldest">Oldest</option>
        @if ($area->hasDistance()) <option value="nearest">Nearest</option> @endif
    </select>
    <flux:icon.chevron-down class="size-4"/>
</label>
