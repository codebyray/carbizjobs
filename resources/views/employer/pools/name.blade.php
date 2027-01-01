<div x-data>
    <button type="button" class="em-btn {{ $current ? 'compact' : 'primary' }}" @click="$refs.poolName.showModal()">
        <flux:icon :icon="$current ? 'pencil-square' : 'plus'" class="size-4"/> {{ $current ? 'Rename' : 'New pool' }}
    </button>
    <dialog class="account-dialog" x-ref="poolName" aria-label="{{ $current ? 'Rename pool' : 'New pool' }}" @close="$el.querySelector('form').reset()">
        <form method="post" action="{{ $current ? route('employer.pools.rename', [$company, $current]) : route('employer.pools.create', $company) }}">
            @csrf
            @if ($current)
                @method('PATCH')
                <input type="hidden" name="revision" value="{{ $current->revision }}">
            @endif
            <header>
                <h2>{{ $current ? 'Rename pool' : 'New talent pool' }}</h2>
                <button type="button" aria-label="Close" @click="$refs.poolName.close()"><flux:icon.x-mark class="size-5"/></button>
            </header>
            <div class="dialog-content em-fields">
                <p>Everyone on the {{ $company->name }} hiring team can see this name.</p>
                <label>Pool name<input type="text" name="name" maxlength="60" placeholder="Future service advisors" value="{{ $current?->name }}" required autofocus></label>
            </div>
            <footer>
                <button type="button" class="em-btn" @click="$refs.poolName.close()">Cancel</button>
                <button class="em-btn primary">{{ $current ? 'Save name' : 'Create pool' }}</button>
            </footer>
        </form>
    </dialog>
</div>
