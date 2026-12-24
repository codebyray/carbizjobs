@php($mode = $editing ? 'rename' : 'create')
<dialog class="account-dialog" x-ref="{{ $mode }}" aria-labelledby="{{ $mode }}-list-title" @close="$el.querySelector('form').reset()">
    <form action="{{ $editing ? route('employer.shortlists.rename', [$editing] + $return) : route('employer.shortlists.create', Arr::only($query, ['company'])) }}" method="POST">
        @csrf
        @if ($editing) @method('PATCH') @endif
        <header>
            <h2 id="{{ $mode }}-list-title">{{ $editing ? 'Rename list' : 'New candidate list' }}</h2>
            <button type="button" aria-label="Close" @click="$refs.{{ $mode }}.close()"><flux:icon.x-mark class="size-5"/></button>
        </header>
        <div class="dialog-content em-fields">
            <label>List name<input type="text" name="name" maxlength="60" value="{{ $editing?->name }}" placeholder="Service technicians" required autofocus></label>
        </div>
        <footer>
            <button type="button" class="em-btn" @click="$refs.{{ $mode }}.close()">Cancel</button>
            <button class="em-btn primary">{{ $editing ? 'Save name' : 'Create list' }}</button>
        </footer>
    </form>
</dialog>
