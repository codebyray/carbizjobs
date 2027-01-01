<div class="grid gap-4">
    @if ($hire->stage === 'review')
        <form method="post" action="{{ route('hires.update', $hire) }}" data-confirm="Let {{ $terms['company'] }} know you’ve reviewed the start date, reporting location and hiring contact?">
            @csrf
            @method('PATCH')
            <input type="hidden" name="version" value="{{ $hire->version }}">
            <input type="hidden" name="action" value="confirm">
            <button class="em-btn primary"><flux:icon.check class="size-4"/> Confirm start details</button>
        </form>
    @endif
    <details>
        <summary class="em-link cursor-pointer">Need a correction?</summary>
        <form class="em-fields mt-3 rounded-xl bg-[var(--soft)]" method="post" action="{{ route('hires.update', $hire) }}"
              data-confirm="Ask {{ $terms['company'] }} to review this item? The plan will need to be confirmed again.">
            @csrf
            @method('PATCH')
            <input type="hidden" name="version" value="{{ $hire->version }}">
            <input type="hidden" name="action" value="correct">
            <label>What needs to change?
                <select name="correction" required>
                    <option value="">Choose a detail</option>
                    @foreach (\App\Models\NewHire::CORRECTIONS as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <button class="em-btn">Request correction</button>
        </form>
    </details>
</div>
