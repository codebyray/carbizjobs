@php
    use App\Models\InterviewAnswer;
    $star = ($fields['kind'] ?? '') !== 'accomplishment';
    $heading = ($id ? 'Edit ' : 'New ').($star ? 'STAR answer' : 'accomplishment');
@endphp
<x-employer.layout :title="$heading">
    <a class="em-link" href="{{ route('interviews.answers.index') }}">← Answer library</a>
    <div class="em-heading">
        <div>
            <h1>{{ $heading }}</h1>
            <p>{{ $star ? 'Describe the situation, task, action and result in your own words.' : 'Record what you did and how it helped. You can turn it into a STAR answer later.' }}</p>
        </div>
        <span class="em-badge active"><flux:icon.lock-closed class="size-4"/> Private to you</span>
    </div>
    @if ($conflict ?? false)
        <div class="em-card em-fields" role="alert">
            <strong>Another tab saved changes first.</strong>
            <p>Copy any unsaved text below before loading the latest version.</p>
            <a class="em-link" href="{{ $id ? route('interviews.answers.edit', $id) : route('interviews.answers.index') }}">Load saved version →</a>
        </div>
    @elseif ($problems ?? [])
        <ul class="message error" role="alert">@foreach ($problems as $problem)<li>{{ $problem }}</li>@endforeach</ul>
    @endif
    <form method="post" autocomplete="off" class="practice-layout answer-editor"
          action="{{ $id ? route('interviews.answers.update', $id) : route('interviews.answers.store') }}"
          x-data="{ dirty: false }" @input="dirty = true" @submit="dirty = false"
          @beforeunload.window="if (dirty) { $event.preventDefault(); $event.returnValue = true }">
        @csrf
        @if ($id) @method('PUT') @endif
        <input type="hidden" name="kind" value="{{ $star ? 'star' : 'accomplishment' }}">
        <input type="hidden" name="revision" value="{{ $fields['revision'] ?? 0 }}">
        <div class="em-card em-fields">
            <label>Title
                <input name="title" maxlength="120" required value="{{ $fields['title'] ?? '' }}" placeholder="Reduced repeat repairs by improving final inspections">
            </label>
            @if ($star)
                <label>Interview question (optional)
                    <textarea name="question" rows="2" maxlength="600" placeholder="Tell me about a time you improved a process.">{{ $fields['question'] ?? '' }}</textarea>
                </label>
            @endif
            @if (filled($fields['reference'] ?? null))
                <details class="practice-hint" open>
                    <summary>{{ $star ? 'Your practice answer' : 'Project description' }}</summary>
                    <p class="mt-2 whitespace-pre-line">{{ $fields['reference'] }}</p>
                    <small>Use this for reference. Only what you enter in the fields is saved.</small>
                </details>
            @endif
            <details class="practice-hint">
                <summary>See a sample {{ $star ? 'STAR answer' : 'accomplishment' }}</summary>
                <dl class="answer-story">
                    @if ($star)
                        <div><dt>Situation</dt><dd>Our service advisors often had to call customers back for missing details about intermittent problems.</dd></div>
                        <div><dt>Task</dt><dd>I needed to help technicians get a clearer description at check-in.</dd></div>
                    @endif
                    <div><dt>Action</dt><dd>I asked technicians which details they needed and added three prompts to our intake form about speed, temperature and warning lights.</dd></div>
                    <div><dt>Result</dt><dd>In the next month, calls for missing details fell from twelve to four a week.</dd></div>
                </dl>
            </details>
            @foreach (InterviewAnswer::PARTS as $key => [$label, $hint, $limit])
                @continue(!$star && in_array($key, ['situation', 'task'], true))
                <label>
                    <span class="answer-part"><span aria-hidden="true">{{ $label[0] }}</span>{{ $label }}</span>
                    <small id="hint-{{ $key }}">{{ $hint }}</small>
                    <textarea aria-describedby="hint-{{ $key }}" name="{{ $key }}" rows="{{ $key === 'action' ? 5 : 3 }}" required maxlength="{{ $limit }}">{{ $fields[$key] ?? '' }}</textarea>
                </label>
            @endforeach
        </div>
        <aside>
            <section class="em-card em-fields">
                <h2>Organize your example</h2>
                <label>Automotive role
                    <select name="role">
                        <option value="">Any role</option>
                        @foreach ($roles as $slug => $name)
                            <option value="{{ $slug }}" @selected(($fields['role'] ?? null) === $slug)>{{ $name }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Competency
                    <select name="competency" required>
                        <option value="">Choose a competency</option>
                        @foreach (InterviewAnswer::COMPETENCIES as $key => $label)
                            <option value="{{ $key }}" @selected(($fields['competency'] ?? null) === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Month accomplished (optional)
                    <input name="month" type="month" min="1900-01" max="{{ today()->format('Y-m') }}" value="{{ $fields['month'] ?? '' }}">
                </label>
            </section>
            @can('profile.own.view')
                <section class="em-card em-fields">
                    <h2>Supporting experience</h2>
                    <p class="text-sm">Optional links are private. Your profile and sharing settings stay the same.</p>
                    @if ($projects->isNotEmpty())
                        <label>Portfolio project
                            <select name="portfolio_project_id">
                                <option value="">No project</option>
                                @foreach ($projects as $project)
                                    <option value="{{ $project->id }}" @selected(($fields['portfolio_project_id'] ?? null) == $project->id)>{{ $project->title }}</option>
                                @endforeach
                            </select>
                        </label>
                    @endif
                    @if ($certificates->isNotEmpty())
                        <label>Certification
                            <select name="candidate_certification_id">
                                <option value="">No certification</option>
                                @foreach ($certificates as $certificate)
                                    <option value="{{ $certificate->id }}" @selected(($fields['candidate_certification_id'] ?? null) == $certificate->id)>{{ $certificate->label() }}{{ $certificate->expired() ? ' (expired)' : '' }}</option>
                                @endforeach
                            </select>
                        </label>
                    @endif
                    @if ($skills)
                        <fieldset class="answer-skills">
                            <legend>Profile skills · Up to 12</legend>
                            @foreach ($skills as $key => $skill)
                                <label class="em-check">
                                    <input type="checkbox" name="skills[]" value="{{ $key }}" @checked(in_array($key, $fields['skills'] ?? [], true))> {{ $skill }}
                                </label>
                            @endforeach
                        </fieldset>
                    @elseif ($projects->isEmpty() && $certificates->isEmpty())
                        <p class="text-sm">Your projects, profile skills and certifications will appear here when you add them.</p>
                    @endif
                </section>
            @endcan
        </aside>
        @unless ($conflict ?? false)
            <div class="em-row answer-save">
                <button class="em-btn primary">Save {{ $star ? 'STAR answer' : 'accomplishment' }}</button>
                <a class="em-link" href="{{ route('interviews.answers.index') }}">Cancel</a>
                <small x-cloak x-show="dirty">Unsaved changes</small>
            </div>
        @endunless
    </form>
</x-employer.layout>
