@php($title = $record->exists ? 'Edit question set' : 'New question set')
<x-employer.layout :title="$title">
    <div class="em-editor">
        <a href="{{ route('employer.templates.questions.index') }}" class="em-link">← Question library</a>
        <div class="em-heading">
            <div>
                <h1>{{ $title }}</h1>
                <p>Choose this set when posting a Quick Apply job. Edits here won’t change existing listings.</p>
            </div>
        </div>
        <form method="POST" action="{{ $record->exists ? route('employer.templates.questions.update', $record) : route('employer.templates.questions.store') }}">
            @csrf
            @if ($record->exists) @method('PUT') @endif
            <section class="em-card em-fields">
                <label>Set name
                    <input name="name" maxlength="100" required value="{{ is_string($name = old('name', $record->name)) ? $name : '' }}" placeholder="e.g. Express service technicians">
                </label>
                @include('employer.screening.editor', ['initial' => $record->questions ?? [], 'library' => true])
            </section>
            <div class="em-row">
                <button class="em-btn primary"><flux:icon.bookmark class="size-4"/> Save question set</button>
                <a class="em-link" href="{{ route('employer.templates.questions.index') }}">Cancel</a>
            </div>
        </form>
    </div>
</x-employer.layout>
