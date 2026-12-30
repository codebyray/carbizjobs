@php
    $restore = old('editor') === (string) ($idea?->id ?? 'new');
    $stage = $restore ? old('stage') : ($idea?->stage ?? 'review');
    $published = $restore ? old('published') : $idea?->published;
@endphp
<input type="hidden" name="editor" value="{{ $idea?->id ?? 'new' }}">
<p>Write a summary for everyone. Leave out names, contact details, ticket numbers and private examples.</p>
<label>Board title
    <input name="title" value="{{ $restore ? old('title') : $idea?->title }}" required maxlength="120">
</label>
<label>Public summary
    <textarea name="summary" rows="4" required maxlength="800">{{ $restore ? old('summary') : $idea?->summary }}</textarea>
</label>
<label>Stage
    <select name="stage" required>
        @foreach (\App\Models\FeatureIdea::STAGES as $key => $label)
            <option value="{{ $key }}" @selected($stage === $key)>{{ $label }}</option>
        @endforeach
    </select>
    <small>Released and Not planned close voting.</small>
</label>
<label>Visibility
    <select name="published" required>
        <option value="0" @selected(! $published)>Hidden from the board</option>
        <option value="1" @selected($published)>Public on the feature board</option>
    </select>
</label>
<button class="em-btn primary" type="submit">{{ $idea ? 'Save changes' : 'Create and link request' }}</button>
