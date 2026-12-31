@php
    $goalForm = $kind === 'goals';
    $editor = $kind.'-'.($item?->id ?? 'new');
    $retry = $errors->any() && ! $errors->has('revision') && old('editor') === $editor
        && (! $item || old('revision') === (string) $item->revision);
    $value = fn ($key, $default = '') => $retry ? (is_scalar(old($key)) ? old($key) : '') : $default;
    $heading = $goalForm ? ($item ? 'Edit goal' : 'Add goal') : ($item ? 'Edit training' : 'Log training');
@endphp
<dialog id="{{ $editor }}" class="account-dialog development-editor" aria-labelledby="{{ $editor }}-title"
    x-data="{ blank: true }" @if ($retry) x-init="$nextTick(() => $el.showModal())" @endif>
    <form method="POST" action="{{ route('candidate.development.'.$kind.($item ? '.update' : '.store'), $item ? [$item] : []) }}">
        @csrf
        <input type="hidden" name="editor" value="{{ $editor }}">
        @if ($item)
            @method('PUT')
            <input type="hidden" name="revision" value="{{ $item->revision }}">
        @endif
        <header>
            <h2 id="{{ $editor }}-title">{{ $heading }}</h2>
            <button type="button" aria-label="Close" @click="$root.close()"><flux:icon.x-mark class="size-5"/></button>
        </header>
        <div class="dialog-content em-fields">
            @if ($retry)<p role="alert">{{ $errors->first() }}</p>@endif
            <label>{{ $goalForm ? 'Goal' : 'Course or training' }}
                <input required maxlength="120" name="title" autofocus value="{{ $value('title', $item?->title) }}"
                    placeholder="{{ $goalForm ? 'Earn my next certification' : 'Advanced diagnostics workshop' }}">
            </label>
            @if ($goalForm)
                <label>Target role (optional)
                    <select name="role">
                        <option value="">No specific role</option>
                        @include('candidate.development-roles', ['chosen' => $value('role', $item ? $item->role : $selected)])
                    </select>
                </label>
                <label>Target date (optional)
                    <input type="date" name="target_on" value="{{ $value('target_on', $item?->target_on?->toDateString()) }}">
                </label>
                <label>Milestones (optional)
                    <textarea x-init="blank = !$el.value" @input="blank = !$el.value" rows="4" name="milestones" maxlength="1600" placeholder="Choose a course&#10;Finish practice tests">{{ $value('milestones', implode("\n", array_column($item?->milestones ?? [], 'title'))) }}</textarea>
                    <small>One per line, up to {{ \App\Models\CareerGoal::STEPS }}. {{ $item ? 'Renaming a milestone resets its progress.' : 'Check them off as you go.' }}</small>
                </label>
                @if (! $item && $suggestions)
                    @php($ideas = collect($suggestions)->map(fn ($idea) => Str::limit((Str::startsWith($idea['label'], ['ASE ', 'Manufacturer']) ? 'Prepare for ' : 'Practice ').$idea['label'], 120, ''))->implode("\n"))
                    <button class="em-link" type="button" @click="const fields = $el.form.elements; fields.role.value = @js($selected); fields.milestones.value = @js($ideas); fields.milestones.focus(); blank = false"
                        x-show="blank">
                        Use {{ $role['title'] }} suggestions
                    </button>
                @endif
            @else
                <label>Provider (optional)
                    <input name="provider" maxlength="120" value="{{ $value('provider', $item?->provider) }}">
                </label>
                <label>Completion date
                    <input type="date" required name="completed_on" max="{{ today()->toDateString() }}"
                        value="{{ $value('completed_on', ($item?->completed_on ?? today())->toDateString()) }}">
                </label>
                <label>Hours (optional)
                    <input type="number" name="hours" min="0.01" max="9999.99" step="0.01" value="{{ $value('hours', $item?->hours) }}">
                </label>
                <p>Training history is private. Add credentials separately under Certifications.</p>
            @endif
        </div>
        <footer>
            <button class="em-btn compact" type="button" @click="$root.close()">Cancel</button>
            <button class="em-btn primary compact" type="submit">{{ $goalForm ? 'Save goal' : 'Save training' }}</button>
        </footer>
    </form>
</dialog>
