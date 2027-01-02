@php use App\Models\InterviewQuestion; @endphp
<x-employer.layout title="Interview questions">
    <div class="em-heading">
        <div>
            <h1>Interview questions</h1>
            <p>Manage practice prompts and coaching tips. Changes apply to new sessions.</p>
        </div>
        <div class="em-row">
            @can('audit.view')
                <a class="em-btn" href="{{ route('admin.audit.index', ['area' => 'Interview questions']) }}">Audit log</a>
            @endcan
            <a class="em-btn primary" href="{{ route('admin.interview-questions.create') }}"><flux:icon.plus class="size-4"/> New question</a>
        </div>
    </div>
    <section class="portal-section">
        <header class="portal-section-title">
            <h2><flux:icon.question-mark-circle class="size-5"/> Question library</h2>
            <span>{{ $questions->total() }} {{ Str::plural('question', $questions->total()) }}</span>
        </header>
        <form class="portal-filter" role="search" method="get">
            <label>
                <flux:icon.magnifying-glass class="size-5"/>
                <input type="search" name="q" aria-label="Search questions" placeholder="Search questions" maxlength="100" value="{{ $filters['q'] ?? '' }}">
            </label>
            <select name="role" aria-label="Role">
                <option value="">Any role</option>
                @foreach (['shared' => 'Shared questions'] + $roles as $slug => $name)
                    <option value="{{ $slug }}" @selected(($filters['role'] ?? null) === $slug)>{{ $name }}</option>
                @endforeach
            </select>
            <select name="topic" aria-label="Topic">
                <option value="">Any topic</option>
                @foreach (InterviewQuestion::TOPICS as $key => $label)
                    <option value="{{ $key }}" @selected(($filters['topic'] ?? null) === $key)>{{ $label }}</option>
                @endforeach
            </select>
            <select name="published" aria-label="Status">
                <option value="">Any status</option>
                <option value="1" @selected(($filters['published'] ?? '') === '1')>Published</option>
                <option value="0" @selected(($filters['published'] ?? '') === '0')>Draft</option>
            </select>
            <button class="em-btn primary">Filter</button>
            @if ($filters)<a class="em-link" href="{{ route('admin.interview-questions.index') }}">Reset</a>@endif
        </form>
        @forelse ($questions as $question)
            <article class="practice-item">
                <div>
                    <div class="em-row mb-2">
                        <span class="em-badge {{ $question->published ? 'active' : 'draft' }}">{{ $question->published ? 'Published' : 'Draft' }}</span>
                        <small>{{ $roles[$question->role] ?? $question->role ?? 'All roles' }} · {{ InterviewQuestion::TOPICS[$question->topic] }}</small>
                    </div>
                    <strong>{{ $question->title }}</strong>
                    <p class="mt-1 text-sm">{{ $question->guidance }}</p>
                </div>
                <a class="em-btn compact" href="{{ route('admin.interview-questions.edit', $question) }}">Edit<span class="sr-only"> {{ $question->title }}</span></a>
            </article>
        @empty
            <p class="p-6">No questions match these filters.</p>
        @endforelse
    </section>
    {{ $questions->links() }}
</x-employer.layout>
