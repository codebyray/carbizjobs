@props(['title', 'description', 'access', 'value', 'summary', 'allowed', 'paused' => false])
<label class="flex min-w-0 flex-wrap items-center gap-3 border-t border-[var(--line)] py-4 last:pb-0 has-checked:bg-[var(--soft)]">
    @if ($allowed)
        <input type="checkbox" class="size-4 shrink-0 accent-blue-700" name="items[]" value="{{ $value }}"
            x-model="selected" data-revoke="{{ $summary }}">
    @endif
    <span class="min-w-0 flex-1 basis-44 wrap-anywhere">
        <strong class="block">{{ $title }}</strong>
        <span class="mt-1 block text-sm font-medium text-[var(--muted)]">{{ $description }}</span>
    </span>
    <span class="em-badge {{ $paused ? 'pending' : 'active' }}">{{ $access }}</span>
</label>
