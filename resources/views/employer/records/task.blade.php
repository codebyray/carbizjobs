@php
    $manage = $task->canManage(auth()->user(), $card);
    $mine = $task->assignee_id === auth()->id();
    $late = $task->due_on->toDateString() < $today;
    $update = route('employer.pipeline.tasks.update', [$card, $task]);
    $choices = $assignees->except($task->assignee_id);
@endphp
<article class="record-content">
    <div class="em-row justify-between">
        <strong>{{ $task->title }}</strong>
        <span class="em-badge {{ $late ? 'rejected' : 'draft' }}">{{ $late ? 'Overdue' : 'Due' }} · {{ $task->due_on->format('M j, Y') }}</span>
    </div>
    <p>Assigned to {{ $mine ? 'you' : ($task->assignee?->name ?? 'Former teammate') }}</p>
    @if ($editable && ($manage || $mine))
        <div class="em-row">
            @foreach (['completed' => 'Complete task', 'cancelled' => 'Cancel task'] as $action => $label)
                @continue(!$manage && $action === 'cancelled')
                <form method="POST" action="{{ $update }}" data-confirm="{{ $action === 'completed' ? 'Mark this task complete for the team?' : 'Cancel this task? It will stay in task history.' }}">
                    @csrf @method('PATCH')
                    <input type="hidden" name="revision" value="{{ $task->revision }}">
                    <input type="hidden" name="action" value="{{ $action }}">
                    <button class="em-btn compact {{ $action === 'completed' ? 'primary' : 'danger' }}">{{ $label }}</button>
                </form>
            @endforeach
        </div>
        @if ($manage && $choices->isNotEmpty())
            <details>
                <summary class="em-btn compact">Reassign</summary>
                <form class="em-fields" method="POST" action="{{ $update }}" data-confirm="Transfer this task to the selected person? The due date stays the same.">
                    @csrf @method('PATCH')
                    <input type="hidden" name="revision" value="{{ $task->revision }}">
                    <input type="hidden" name="action" value="reassigned">
                    <label>New assignee
                        <select name="assignee" required>
                            @foreach ($choices as $person)
                                <option value="{{ $person->id }}">{{ $person->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <button class="em-btn compact primary">Reassign task</button>
                </form>
            </details>
        @endif
    @endif
</article>
