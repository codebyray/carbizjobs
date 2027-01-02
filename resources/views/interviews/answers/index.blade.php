@php use App\Models\InterviewAnswer; @endphp
<x-employer.layout title="Answer library">
    <div class="em-heading">
        <div>
            <h1>Answer library</h1>
            <p>Keep your accomplishments and interview answers together. Only you can see them.</p>
        </div>
        @can('applications.own.update')
            <div class="em-row">
                <a class="em-btn" href="{{ route('interviews.answers.create', ['kind' => 'accomplishment']) }}"><flux:icon.trophy class="size-4"/> Add accomplishment</a>
                <a class="em-btn primary" href="{{ route('interviews.answers.create') }}"><flux:icon.plus class="size-4"/> New STAR answer</a>
            </div>
        @endcan
    </div>
    <nav class="em-tabs" aria-label="Library entries">
        @foreach (['' => 'All entries', 'accomplishment' => 'Accomplishments', 'star' => 'STAR answers'] as $key => $label)
            <a href="{{ route('interviews.answers.index', array_filter(['kind' => $key] + $filters)) }}"
               @if (($filters['kind'] ?? '') === $key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>
    <section class="portal-section">
        <header class="portal-section-title">
            <h2><flux:icon.lock-closed class="size-5"/> My library</h2>
            <a class="em-link" href="{{ route('interviews.practice.index') }}">Interview practice →</a>
        </header>
        <form class="portal-filter answer-filters" method="get">
            @isset($filters['kind'])<input type="hidden" name="kind" value="{{ $filters['kind'] }}">@endisset
            <select name="role" aria-label="Automotive role">
                <option value="">All roles</option>
                @foreach ($roles as $slug => $name)
                    <option value="{{ $slug }}" @selected(($filters['role'] ?? null) === $slug)>{{ $name }}</option>
                @endforeach
            </select>
            <select name="competency" aria-label="Competency">
                <option value="">All competencies</option>
                @foreach (InterviewAnswer::COMPETENCIES as $key => $label)
                    <option value="{{ $key }}" @selected(($filters['competency'] ?? null) === $key)>{{ $label }}</option>
                @endforeach
            </select>
            <button class="em-btn primary">Filter</button>
            @if ($filters)<a class="em-link" href="{{ route('interviews.answers.index') }}">Reset</a>@endif
        </form>
        @forelse ($answers as $answer)
            @php
                $details = $answer->details;
                $project = $projects->get($answer->portfolio_project_id);
                $certificate = $certificates->get($answer->candidate_certification_id);
                $linked = array_intersect_key($skills, array_flip($details['skills'] ?? []));
            @endphp
            <article class="answer-entry">
                <div class="prep-heading">
                    <div class="em-row">
                        <span class="em-badge {{ $answer->kind === 'star' ? 'active' : 'pending' }}">{{ InterviewAnswer::KINDS[$answer->kind] }}</span>
                        <small>{{ $roles[$answer->role] ?? $answer->role ?? 'Any role' }} · {{ InterviewAnswer::COMPETENCIES[$answer->competency] }}</small>
                    </div>
                    @if (!empty($details['month']))<small>{{ \Carbon\CarbonImmutable::parse($details['month'].'-01')->format('M Y') }}</small>@endif
                </div>
                <h2>{{ $answer->title }}</h2>
                @if (!empty($details['question']))<p>{{ $details['question'] }}</p>@endif
                <p><strong>Result</strong> · {{ $details['result'] }}</p>
                <details class="practice-group">
                    <summary>{{ $answer->kind === 'star' ? 'Read STAR answer' : 'View accomplishment' }}</summary>
                    <dl class="answer-story">
                        @foreach (InterviewAnswer::PARTS as $field => [$label])
                            @isset($details[$field])
                                <div><dt>{{ $label }}</dt><dd class="whitespace-pre-line">{{ $details[$field] }}</dd></div>
                            @endisset
                        @endforeach
                    </dl>
                    @if ($project || $certificate || $linked)
                        <div class="answer-evidence">
                            @if ($project)<a class="em-link" href="{{ route('candidate.portfolio.index') }}#project-{{ $project->id }}">Project · {{ $project->title }} →</a>@endif
                            @if ($certificate)<a class="em-link" href="{{ route('candidate.certifications.index') }}#credential-{{ $certificate->id }}">Certification · {{ $certificate->label() }}{{ $certificate->expired() ? ' (expired)' : '' }} →</a>@endif
                            @if ($linked)<p>Skills · {{ implode(', ', $linked) }}</p>@endif
                        </div>
                    @endif
                </details>
                @can('applications.own.update')
                    <div class="em-row">
                        @if ($answer->kind === 'accomplishment')
                            <a class="em-btn compact primary" href="{{ route('interviews.answers.create', ['example' => $answer->id]) }}">Build STAR answer</a>
                        @endif
                        <a class="em-btn compact" href="{{ route('interviews.answers.edit', $answer) }}">Edit<span class="sr-only"> {{ $answer->title }}</span></a>
                        <form method="post" action="{{ route('interviews.answers.destroy', $answer) }}" data-confirm="Delete this library entry? Copies saved in other answers, practice sessions or interview notes will remain.">
                            @csrf @method('DELETE')
                            <input type="hidden" name="revision" value="{{ $answer->revision }}">
                            <button class="em-link answer-delete">Delete<span class="sr-only"> {{ $answer->title }}</span></button>
                        </form>
                    </div>
                @endcan
            </article>
        @empty
            <div class="em-empty">
                @if ($filters)
                    <h2>No entries match these filters</h2>
                    <a class="em-link" href="{{ route('interviews.answers.index') }}">Show all entries</a>
                @else
                    <flux:icon.trophy class="size-7"/>
                    <h2>Start with a moment you’re proud of</h2>
                    <p>Record a tough repair, a customer you helped or an improvement to your team’s workflow. Build a STAR answer by adding the situation and your task.</p>
                @endif
            </div>
        @endforelse
    </section>
    {{ $answers->links() }}
</x-employer.layout>
