@php
    use App\Models\InterviewQuestion;
    $groups = $library->groupBy('topic');
    $size = $topic ? min(3, $library->count()) : $groups->count();
    $roleName = $roles[$role] ?? 'All automotive roles';
@endphp
<x-employer.layout title="Interview practice">
    <a class="em-link" href="{{ $meeting ? route('interviews.prepare', $meeting) : route('interviews.index') }}">← {{ $meeting ? 'Interview preparation' : 'Interviews' }}</a>
    <div class="em-heading">
        <div>
            <h1>Interview practice</h1>
            <p>{{ $meeting ? $meeting->position().' · '.$meeting->companyName() : 'Rehearse automotive interview questions at your own pace.' }}</p>
        </div>
        <div class="em-row">
            <a class="em-btn compact" href="{{ route('interviews.answers.index') }}"><flux:icon.bookmark class="size-4"/> Answer library</a>
            <a class="em-btn compact" href="{{ route('interviews.readiness') }}"><flux:icon.chart-bar class="size-4"/> Interview readiness</a>
            <span class="em-badge active"><flux:icon.lock-closed class="size-4"/> Private to you</span>
            @if ($sessions->total())
                <a class="em-link practice-jump" href="#my-practice">My sessions ↓</a>
            @endif
        </div>
    </div>

    <div class="practice-layout" x-data="{ changed: false }">
        <div>
            <section class="em-card em-fields">
                <h2>Choose your practice</h2>
                <form method="get" action="{{ route('interviews.practice.index') }}" class="practice-picker" @change="changed = true">
                    @if ($meeting)<input type="hidden" name="interview" value="{{ $meeting->id }}">@endif
                    <label>Automotive role
                        <select name="role">
                            <option value="">All automotive roles</option>
                            @foreach ($roles as $slug => $name)
                                <option value="{{ $slug }}" @selected($role === $slug)>{{ $name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>Focus
                        <select name="topic">
                            <option value="">Mixed practice</option>
                            @foreach (InterviewQuestion::TOPICS as $key => $label)
                                <option value="{{ $key }}" @selected($topic === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <button class="em-btn">Apply filters</button>
                </form>
                <p x-show="changed" x-cloak class="practice-hint">Apply filters to load your new question selection.</p>
                @if ($size)
                    <div class="practice-start" x-show="!changed">
                        <div>
                            <strong>{{ $roleName }} · {{ InterviewQuestion::TOPICS[$topic] ?? 'Mixed practice' }}</strong>
                            <p>{{ $size }} {{ Str::plural('question', $size) }} · Answer aloud or in writing, then rate yourself.</p>
                        </div>
                        @can('applications.own.update')
                            <button class="em-btn primary" form="start-practice">Start practice <flux:icon.arrow-right class="size-4"/></button>
                        @endcan
                    </div>
                @else
                    <p>No questions are published for this selection. Try another role or focus.</p>
                @endif
            </section>
            @if ($size)
                <form method="post" id="start-practice" x-show="!changed" action="{{ route('interviews.practice.store') }}">
                    @csrf
                    @if ($meeting)<input type="hidden" name="interview" value="{{ $meeting->id }}">@endif
                    <input type="hidden" name="role" value="{{ $role }}">
                    <input type="hidden" name="topic" value="{{ $topic }}">
                    <section class="em-card em-fields">
                        <h2>Question library</h2>
                        <p>Choose one question to rehearse on its own. {{ $role ? 'Questions for your role appear first within each topic.' : 'Select a role above for more specific questions.' }}</p>
                        @foreach ($groups as $key => $questions)
                            <details class="practice-group" @if ($loop->first) open @endif>
                                <summary>{{ InterviewQuestion::TOPICS[$key] }} · {{ $questions->count() }}</summary>
                                @foreach ($questions as $question)
                                    <div class="practice-item">
                                        <div>
                                            <small>{{ $question->role ? $roleName : 'All roles' }}</small>
                                            <p>{{ $question->title }}</p>
                                        </div>
                                        @can('applications.own.update')
                                            <button class="em-btn compact" name="question" value="{{ $question->id }}">Practice<span class="sr-only"> {{ $question->title }}</span></button>
                                        @endcan
                                    </div>
                                @endforeach
                            </details>
                        @endforeach
                    </section>
                </form>
            @endif
        </div>
        <aside class="em-card em-fields scroll-mt-28" id="my-practice">
            <h2>My sessions</h2>
            <p class="text-sm">Only you can see your sessions, answers and self-assessments. You can delete a session at any time.</p>
            @forelse ($sessions as $session)
                <a class="practice-history" href="{{ route('interviews.practice.show', $session) }}">
                    <strong>{{ $session->role_name }}</strong>
                    <p>{{ InterviewQuestion::TOPICS[$session->topic] ?? 'Mixed practice' }} · {{ $session->answered() }} of {{ count($session->questions) }} rated</p>
                    <div class="prep-heading">
                        <small>{{ $session->updated_at->diffForHumans() }}</small>
                        <span class="em-link">{{ $session->completed_at ? 'Review' : 'Resume' }} →</span>
                    </div>
                </a>
            @empty
                <p class="practice-hint">Your first session will appear here when you start practicing.</p>
            @endforelse
            {{ $sessions->fragment('my-practice')->links('pagination::simple-tailwind') }}
        </aside>
    </div>
</x-employer.layout>
