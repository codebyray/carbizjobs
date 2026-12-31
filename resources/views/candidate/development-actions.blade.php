<div class="development-buttons">
    @unless ($kind === 'goals' && $item->completed_on)
        <button class="em-btn compact" aria-label="Edit {{ $item->title }}" aria-haspopup="dialog"
            @click="document.getElementById('{{ $kind }}-{{ $item->id }}').showModal()">
            <flux:icon.pencil-square class="size-4"/> Edit
        </button>
        @include('candidate.development-editor')
    @endunless
    <form method="POST" action="{{ route('candidate.development.'.$kind.'.destroy', $item) }}"
        data-confirm="Permanently delete “{{ $item->title }}”{{ $kind === 'goals' ? ' and its milestones' : '' }}?">
        @csrf @method('DELETE')
        <input type="hidden" name="revision" value="{{ $item->revision }}">
        <button class="em-btn compact danger" aria-label="Delete {{ $item->title }}"><flux:icon.trash class="size-4"/> Delete</button>
    </form>
</div>
