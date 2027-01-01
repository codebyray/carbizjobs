@php
    $back = route('hires.templates.index', ['company' => $company]);
    $name = $template?->name ?? $starter['name'] ?? '';
    $editor = ($template?->id ?? 'new').'-'.$company->id;
    if ($errors->any() && old('editor') === $editor) {
        $name = is_string(old('name')) ? old('name') : $name;
        $department = old('department_id');
        if (is_array(old('items')) && old('items')) {
            $items = collect(old('items'))->filter(fn ($row) => is_array($row))->take(\App\Models\HireChecklist::MAX_ITEMS)->values()->all();
        }
    }
@endphp
<x-employer.layout title="Checklist templates">
    <a class="em-link" href="{{ $back }}">← Checklist templates</a>
    <div class="em-heading">
        <div>
            <h1>{{ $template ? 'Edit checklist template' : 'New checklist template' }}</h1>
            <p>{{ $company->name }} · Changes apply only when you add this template to a hire.</p>
        </div>
    </div>
    <form method="post" action="{{ $template ? route('hires.templates.update', [$company, $template]) : route('hires.templates.store', $company) }}"
          x-data="{ rows: @js($items), limit: {{ \App\Models\HireChecklist::MAX_ITEMS }} }">
        @csrf
        <input type="hidden" name="editor" value="{{ $editor }}">
        @if ($template)
            @method('PATCH')
            <input type="hidden" name="revision" value="{{ $template->revision }}">
        @endif
        <div class="em-card em-fields">
            <div class="em-pair">
                <label>Template name<input name="name" required maxlength="100" value="{{ $name }}"></label>
                <label>Department
                    <select name="department_id">
                        <option value="">All departments</option>
                        @foreach ($departments as $option)
                            <option value="{{ $option->id }}" @selected($option->id == $department)>{{ $option->name }}</option>
                        @endforeach
                    </select>
                </label>
            </div>
        </div>
        <section class="em-card em-fields">
            <h2>Checklist tasks</h2>
            <p class="text-sm">Deadlines use calendar days from the start date. Enter −2 for two days before, 0 for the start day or 3 for three days after. Both people will see all tasks. Keep sensitive employee information in your HR system.</p>
            <template x-for="(row, i) in rows">
                <div class="hire-template-row">
                    <label>Task <span x-text="i+1"></span>
                        <input :name="'items['+i+'][title]'" x-model="row.title" required maxlength="160" placeholder="Arrange a shop tour">
                    </label>
                    <label>Assigned to
                        <select :name="'items['+i+'][assignee]'" x-model="row.assignee" required>
                            <option value="employer">Employer</option>
                            <option value="candidate">Candidate</option>
                        </select>
                    </label>
                    <label>Days from start
                        <input type="number" :name="'items['+i+'][day_offset]'" x-model="row.day_offset" min="-90" max="90" required>
                    </label>
                    <button type="button" class="em-btn compact danger" :disabled="rows.length === 1" :aria-label="'Remove task '+(i+1)" @click="rows.splice(i, 1)">
                        <flux:icon.trash class="size-4"/> Remove
                    </button>
                </div>
            </template>
            <button class="em-btn compact" type="button" :disabled="rows.length >= limit" @click="rows.push({title: '', assignee: 'employer', day_offset: 0})">
                <flux:icon.plus class="size-4"/> Add task
            </button>
        </section>
        <div class="em-row">
            <button class="em-btn primary"><flux:icon.check class="size-4"/> Save template</button>
            <a class="em-btn" href="{{ $back }}">Cancel</a>
        </div>
    </form>
</x-employer.layout>
