@php
    $ids = $items->pluck('id')->map(fn ($id) => (string) $id)->values();
    $searching = $source === 'search';
@endphp
<form id="bulk-shortlist" method="post" action="{{ route('employer.shortlists.bulk') }}" class="talent-bulk"
      x-data="{ operation: '{{ $searching ? 'save' : 'add' }}', listName: @js($searching ? '' : $selected?->name) }"
      data-confirm="Update the selected candidates?"
      :data-confirm="picked.length + (picked.length === 1 ? ' candidate' : ' candidates') + (operation === 'save' ? ' will be saved to your account.' : (operation === 'add' ? ' will be added to ' : ' will be removed from ') + listName + '. Your other lists and notes will stay intact.')">
    @csrf
    <input type="hidden" name="company" value="{{ $tools->company->id }}">
    <input type="hidden" name="source" value="{{ $source }}">
    <label class="em-check">
        <input type="checkbox" :checked="picked.length === {{ $ids->count() }}"
               x-effect="$el.indeterminate = picked.length > 0 && picked.length < {{ $ids->count() }}"
               @change="picked = $event.target.checked ? @js($ids) : []">
        <span x-text="picked.length ? picked.length + ' selected' : 'Select page'">Select page</span>
    </label>
    <select name="operation" x-model="operation" aria-label="Bulk action">
        @if ($searching)<option value="save">Save candidates</option>@endif
        @if ($lists->isNotEmpty())<option value="add">Add to list</option>@endif
        @unless ($searching)<option value="remove">Remove from list</option>@endunless
    </select>
    <select @change="listName = $el.selectedOptions[0].textContent" name="target" x-show="operation !== 'save'" :disabled="operation === 'save'" aria-label="Target shortlist" required>
        <option value="">Choose a list</option>
        @foreach ($lists as $list)
            <option value="{{ $list->id }}" @selected(! $searching && $list->is($selected))>{{ $list->name }}</option>
        @endforeach
    </select>
    <button class="em-btn primary" :disabled="!picked.length"><flux:icon.check class="size-4"/> Apply</button>
</form>
