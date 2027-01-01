@php
    $rows = session()->hasOldInput() ? old('application_questions', []) : $initial;
    $groups = ['Automotive starters' => config('screening')];
    if (auth()->user()->can('jobs.own.create')) {
        $groups['My question sets'] = auth()->user()->screeningSets()->orderBy('name')->get(['name', 'questions'])->pluck('questions', 'name')->all();
    }
    $sets = [];
    foreach ($groups as $group => $collection) {
        foreach ($collection as $name => $questions) {
            $sets[] = compact('group', 'name', 'questions');
        }
    }
@endphp
<div class="screening-editor grid min-w-0 gap-4" x-data="screeningEditor(@js($rows), @js($sets), {{ \App\Models\JobListing::MAX_QUESTIONS }}, @js(\App\Support\ScreeningQuestions::TYPES))">
    <p>Add up to {{ \App\Models\JobListing::MAX_QUESTIONS }} job-related questions. Ask about skills, equipment or availability. Leave out sensitive personal information.</p>
    <div class="grid gap-3">
        <label>Question library
            <select x-model="selected">
                <option value="">Choose a set to preview</option>
                @foreach ($groups as $group => $collection)
                    @if ($collection)
                        <optgroup label="{{ $group }}">
                            @foreach ($sets as $index => $set)
                                @if ($set['group'] === $group)<option value="{{ $index }}">{{ $set['name'] }}</option>@endif
                            @endforeach
                        </optgroup>
                    @endif
                @endforeach
            </select>
        </label>
        <div class="screening-box" x-cloak x-show="selected !== ''">
            <template x-for="(item, i) in preview" :key="selected + '-' + i">
                <div class="em-row">
                    <div class="em-main">
                        <strong x-text="item.prompt"></strong>
                        <p class="text-sm" x-text="types[item.type] + (item.required ? ' · Required' : ' · Optional')"></p>
                    </div>
                    <button type="button" class="em-btn compact" :disabled="full || contains(item)" @click="add(item)" :aria-label="'Add ' + item.prompt">
                        <flux:icon.plus class="size-4"/><span x-text="contains(item) ? 'Added' : 'Add'"></span>
                    </button>
                </div>
            </template>
            <button class="em-btn compact primary" type="button" :disabled="!canAddSet" @click="addSet()">Add entire set</button>
        </div>
    </div>
    <div class="em-row">
        <strong class="em-main" aria-live="polite" x-text="'Questions · ' + rows.length + ' of ' + limit"></strong>
        <button class="em-btn compact" type="button" @click="add()" :disabled="full"><flux:icon.plus class="size-4"/> Add question</button>
    </div>
    <template x-for="(row, i) in rows" :key="row.key">
        <div class="screening-box">
            <div class="em-row">
                <strong class="em-main" x-text="'Question ' + (i + 1)"></strong>
                <button class="em-btn compact" type="button" x-show="i > 0" @click="moveUp(i)" :aria-label="'Move question ' + (i + 1) + ' up'">
                    <flux:icon.arrow-up class="size-4"/> Move up
                </button>
                <button class="em-btn compact danger" type="button" @click="rows.splice(i, 1)" :aria-label="'Remove question ' + (i + 1)">
                    <flux:icon.trash class="size-4"/> Remove
                </button>
            </div>
            <label>Question
                <input :name="field(i, 'prompt')" x-model="row.prompt" maxlength="200" required placeholder="What shop equipment have you used?">
            </label>
            <div class="em-pair">
                <label>Answer type
                    <select :name="field(i, 'type')" x-model="row.type">
                        @foreach (\App\Support\ScreeningQuestions::TYPES as $key => $label)
                            <option value="{{ $key }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Response
                    <select :name="field(i, 'required')" x-model="row.required">
                        <option value="1">Required</option>
                        <option value="0">Optional</option>
                    </select>
                </label>
            </div>
            <label x-show="row.type === 'choice'">Choices
                <textarea :name="field(i, 'choices')" x-model="row.choices" rows="4" :disabled="row.type !== 'choice'" :required="row.type === 'choice'"></textarea>
                <small>Enter 2–8 distinct choices, one per line. Candidates select one.</small>
            </label>
            <small x-show="row.type === 'number'">Include the unit in the question. Answers can have up to two decimal places.</small>
        </div>
    </template>
    @if (!($library ?? false))
        @can('jobs.own.create')
            <div class="em-row">
                <small>You can save these questions from the job preview.</small>
                <a class="em-link" href="{{ route('employer.templates.questions.index') }}" target="_blank" rel="noopener">Manage library ↗</a>
            </div>
        @endcan
    @endif
</div>
