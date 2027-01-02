@php use App\Models\InterviewQuestion; @endphp
<x-employer.layout title="Interview questions">
    <div class="em-editor">
        <a class="em-link" href="{{ route('admin.interview-questions.index') }}">← Question library</a>
        <div class="em-heading">
            <div>
                <h1>{{ $question->exists ? 'Edit question' : 'New question' }}</h1>
                <p>Published questions are available in new practice sessions. Existing sessions keep the original wording.</p>
            </div>
        </div>
        <form method="post" class="em-card em-fields" action="{{ $question->exists ? route('admin.interview-questions.update', $question) : route('admin.interview-questions.store') }}">
            @csrf
            @if ($question->exists)
                @method('PUT')
                <input type="hidden" name="revision" value="{{ old('revision', $question->revision) }}">
            @endif
            <div class="em-pair">
                <label>Automotive role
                    <select name="role">
                        <option value="">All roles</option>
                        @foreach ($roles as $slug => $name)
                            <option value="{{ $slug }}" @selected(old('role', $question->role) === $slug)>{{ $name }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Topic
                    <select name="topic" required>
                        <option value="">Choose a topic</option>
                        @foreach (InterviewQuestion::TOPICS as $key => $label)
                            <option value="{{ $key }}" @selected(old('topic', $question->topic) === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
            </div>
            <label>Interview question
                <textarea name="title" rows="4" required maxlength="600">{{ old('title', $question->title) }}</textarea>
            </label>
            <label>Coaching tip
                <textarea name="guidance" rows="4" required maxlength="1000">{{ old('guidance', $question->guidance) }}</textarea>
                <small>Help candidates structure an answer using examples from their own experience.</small>
            </label>
            <label>Visibility
                <select name="published">
                    <option value="0">Draft</option>
                    <option value="1" @selected(old('published', $question->published))>Published</option>
                </select>
            </label>
            <button class="em-btn primary">Save question</button>
        </form>
        @if ($question->exists)
            <form method="post" action="{{ route('admin.interview-questions.destroy', $question) }}"
                  data-confirm="Delete this question from the library? Existing practice sessions keep their original copy.">
                @csrf @method('DELETE')
                <input type="hidden" name="revision" value="{{ $question->revision }}">
                <button class="em-link" style="color:var(--negative)">Delete question</button>
            </form>
        @endif
    </div>
</x-employer.layout>
