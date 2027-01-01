@php
    $canEdit = $viewer->can('applications.own.update');
    $manage = $owner && $canEdit;
    $start = $hire->startDay();
    $today = now($zone)->toDateString();
    $assigned = $owner ? 'employer' : 'candidate';
    $tasks = $hire->tasks->sortBy(fn ($task) => [(int) (bool) $task->completed_at, $task->day_offset, $task->id]);
@endphp
@if ($manage || $tasks->isNotEmpty())
    <section id="checklist" class="em-card scroll-mt-28">
        <header class="portal-section-title flex-wrap gap-2">
            <h2><flux:icon.clipboard-document-list class="size-5"/> Onboarding checklist</h2>
            <span class="text-sm font-semibold">{{ $tasks->whereNotNull('completed_at')->count() }} of {{ $tasks->count() }} tasks done</span>
        </header>
        <div class="grid gap-3 p-5">
            <p class="text-sm">Both people can see these tasks. Only the assignee can mark a task complete or reopen it. Open deadlines move with the start date.</p>
            @if ($manage)
                <div class="flex flex-wrap gap-2">
                    <a class="em-btn compact" href="{{ route('hires.templates.index', ['company' => $hire->offer->employer_id]) }}"><flux:icon.rectangle-stack class="size-4"/> Checklist templates</a>
                </div>
                @if ($templates->isNotEmpty())
                    <details class="hire-expander" x-data="{ selected: '{{ $templates->first()->id }}' }">
                        <summary class="em-btn compact primary"><flux:icon.document-duplicate class="size-4"/> Use template</summary>
                        <p class="my-3 text-sm">Preview tasks for {{ $start->format('M j, Y') }}. Matching task titles will be skipped.</p>
                        @if ($templates->count() > 1)
                            <label class="grid gap-2 mb-3 text-sm font-semibold">Choose a template
                                <select class="rounded-lg border border-[var(--line)] bg-[var(--surface)] p-3 w-full min-w-0" x-model="selected">
                                    @foreach ($templates as $option)
                                        <option value="{{ $option->id }}">{{ $option->name }}</option>
                                    @endforeach
                                </select>
                            </label>
                        @endif
                        @foreach ($templates as $template)
                            <section class="rounded-xl bg-[var(--soft)] p-4 mb-2" x-show="selected === '{{ $template->id }}'" @unless($loop->first) x-cloak @endunless>
                                <strong>{{ $template->name }}</strong>
                                <p class="text-sm">{{ $template->department_id ? $hire->offer->listing->category->department->name : 'All departments' }}</p>
                                <ul class="my-3 grid gap-3 text-sm">
                                    @foreach ($template->items as $item)
                                        <li>{{ $item['title'] }}<p>{{ ucfirst($item['assignee']) }} · Due {{ $start->addDays($item['day_offset'])->format('M j, Y') }}</p></li>
                                    @endforeach
                                </ul>
                                <form method="post" action="{{ route('hires.tasks.store', $hire) }}" data-confirm="Add tasks from {{ $template->name }} to this shared checklist?">
                                    @csrf
                                    <input type="hidden" name="version" value="{{ $hire->version }}">
                                    <input type="hidden" name="action" value="apply">
                                    <input type="hidden" name="template" value="{{ $template->id }}">
                                    <input type="hidden" name="template_revision" value="{{ $template->revision }}">
                                    <button class="em-btn compact primary">Apply template</button>
                                </form>
                            </section>
                        @endforeach
                    </details>
                @elseif ($tasks->isEmpty())
                    <p class="text-sm">Create a template for this company or department, or add a task below.</p>
                @endif
                @include('hires.task-form', ['task' => null])
            @endif
        </div>
        @foreach ($tasks as $task)
            @php
                $mine = $task->assignee === $assigned;
                $due = $task->dueOn($start);
                $late = !$task->completed_at && $due->toDateString() < $today;
                $url = route('hires.tasks.update', [$hire, $task]);
            @endphp
            <article class="hire-task" aria-label="{{ $task->title }}">
                <div class="flex items-start gap-3">
                    <flux:icon :icon="$task->completed_at ? 'check-circle' : 'clock'" class="size-5 shrink-0 text-[var(--blue)]"/>
                    <div>
                        <strong>{{ $task->title }}</strong>
                        <p class="text-sm">{{ ucfirst($task->assignee) }}{{ $mine ? ' (you)' : '' }} · Due {{ $due->format('M j, Y') }}</p>
                        @if ($task->completed_at)
                            <span class="em-badge active">Completed {{ $task->completed_at->setTimezone($zone)->format('M j, Y') }}</span>
                        @elseif ($late)
                            <span class="em-badge rejected">Overdue</span>
                        @elseif ($due->toDateString() === $today)
                            <span class="em-badge pending">Due today</span>
                        @endif
                    </div>
                </div>
                <div class="flex flex-wrap items-start gap-2">
                    @if ($canEdit && $mine)
                        <form method="post" action="{{ $url }}" data-confirm="{{ $task->completed_at ? 'Reopen' : 'Mark complete' }} · {{ $task->title }}?">
                            @csrf @method('PATCH')
                            <input type="hidden" name="version" value="{{ $hire->version }}">
                            <input type="hidden" name="revision" value="{{ $task->revision }}">
                            <input type="hidden" name="action" value="{{ $task->completed_at ? 'reopen' : 'complete' }}">
                            <button class="em-btn compact primary">
                                <flux:icon :icon="$task->completed_at ? 'arrow-path' : 'check'" class="size-4"/> {{ $task->completed_at ? 'Reopen' : 'Mark complete' }}
                            </button>
                        </form>
                    @endif
                    @if ($manage && !$task->completed_at)
                        @include('hires.task-form')
                        <form method="post" action="{{ $url }}" data-confirm="Remove {{ $task->title }} from this hire’s checklist?">
                            @csrf @method('PATCH')
                            <input type="hidden" name="version" value="{{ $hire->version }}">
                            <input type="hidden" name="revision" value="{{ $task->revision }}">
                            <input type="hidden" name="action" value="remove">
                            <button class="em-btn compact danger"><flux:icon.trash class="size-4"/> Remove</button>
                        </form>
                    @endif
                </div>
            </article>
        @endforeach
    </section>
@endif
