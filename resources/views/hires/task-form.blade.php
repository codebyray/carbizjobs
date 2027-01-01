@php
    $key = $hire->getKey().'-'.($task?->id ?? 'new');
    $retry = $errors->any() && old('task_key') === $key && old('version') == $hire->version && old('revision') == $task?->revision;
    $field = fn ($name, $default) => $retry && is_string(old($name)) ? old($name) : $default;
@endphp
<details class="hire-expander" @if ($retry) open @endif>
    <summary class="em-btn compact {{ $task ? '' : 'primary' }}">
        <flux:icon :icon="$task ? 'pencil-square' : 'plus'" class="size-4"/> {{ $task ? 'Edit' : 'Add task' }}
    </summary>
    <form class="em-fields mt-3 rounded-xl bg-[var(--soft)]" method="post" action="{{ $task ? route('hires.tasks.update', [$hire, $task]) : route('hires.tasks.store', $hire) }}"
          data-confirm="Share this task and its deadline with {{ $terms['candidate'] }}?">
        @csrf
        @if ($task)
            @method('PATCH')
            <input type="hidden" name="revision" value="{{ $task->revision }}">
        @endif
        <input type="hidden" name="task_key" value="{{ $key }}">
        <input type="hidden" name="version" value="{{ $hire->version }}">
        <input type="hidden" name="action" value="{{ $task ? 'edit' : 'add' }}">
        <label>Task
            <input name="title" maxlength="160" value="{{ $field('title', $task?->title) }}" placeholder="Arrange a service bay tour" required>
            <small>Keep personal records, banking and tax details out of tasks.</small>
        </label>
        <div class="em-pair">
            <label>Assigned to
                <select name="assignee" required>
                    <option value="employer">Employer</option>
                    <option value="candidate" @selected($field('assignee', $task?->assignee) === 'candidate')>Candidate</option>
                </select>
            </label>
            <label>Due date
                <input name="due_on" type="date" min="{{ $start->subDays(90)->toDateString() }}" max="{{ $start->addDays(90)->toDateString() }}"
                       value="{{ $field('due_on', ($task?->dueOn($start) ?? $start)->toDateString()) }}" required>
                <small>Choose a date within 90 days of {{ $start->format('M j, Y') }}.</small>
            </label>
        </div>
        <button class="em-btn primary compact">{{ $task ? 'Save changes' : 'Save task' }}</button>
    </form>
</details>
