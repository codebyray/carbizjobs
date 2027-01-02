@php
    use App\Models\PortfolioProject;

    $version = $job->applicationVersion($user);
    $retry = old('version') === $version;
    $field = fn ($key) => $retry && is_string(old($key)) ? old($key) : '';
    $choice = $retry ? $field('resume') : $resumes->firstWhere('is_default', true)?->selectionKey();
    $selected = $resumes->first(fn ($resume) => $resume->selectionKey() === $choice)?->selectionKey() ?? '';
    $previous = $retry && is_array(old('projects')) ? old('projects') : [];
    $work = $projects->map(fn ($project) => $project->selectionKey())
        ->filter(fn ($key) => in_array($key, $previous, true))->values()->all();
    $matchFiles = $resumes->mapWithKeys(fn ($item) => [$item->selectionKey() => $item->id]);
@endphp
<x-employer.layout title="Quick Apply">
    <div class="em-editor quick-apply" x-data="applicationReadiness(@js($selected), @js($work), @js($outdated))">
        <a class="em-link" href="{{ $job->publicUrl() }}">← Back to listing</a>
        <div class="em-heading">
            <div>
                <div class="em-kicker">Quick Apply · <span x-text="reviewing ? '2 of 2' : '1 of 2'">1 of 2</span></div>
                <h1 tabindex="-1" x-ref="title">{{ $job->title }}</h1>
                <p>{{ $job->publicCompanyName() }} · {{ $job->workplace === \App\Enums\Workplace::Remote ? 'Remote' : $job->city.', '.$job->state_code }}</p>
            </div>
        </div>
        @if ($job->isSample())
            <p class="message">Sample job. This application goes to the test employer’s inbox. Use fictional information and a test resume.</p>
        @endif
        <form method="POST" action="{{ route('candidate.submissions.store', $job->id) }}"
              x-ref="application" x-init="$nextTick(() => checkMaterials())"
              @input="checkMaterials()" @change="checkMaterials()"
              @submit="if (!reviewing) { $event.preventDefault(); reviewing = true; $nextTick(() => $refs.review.focus()) }">
            @csrf
            <input type="hidden" name="published_at" value="{{ $job->published_at->timestamp }}">
            <input type="hidden" name="version" value="{{ $version }}">
            <section class="em-card em-fields">
                <div class="apply-header">
                    <h2 x-ref="review" tabindex="-1" x-text="reviewing ? 'Review your application' : 'Contact information'">Contact information</h2>
                    <button type="button" x-cloak x-show="reviewing" class="em-btn compact"
                            @click="reviewing = false; $refs.consent.checked = false; $refs.consent.form.elements.share_with_recruiter.checked = false; $nextTick(() => $refs.title.focus())">
                        <flux:icon.pencil-square class="size-4"/> Edit
                    </button>
                </div>
                <div class="em-pair">
                    <div><p>Name</p><strong>{{ $user->name }}</strong></div>
                    <div><p>Verified email</p><strong>{{ $user->email }}</strong></div>
                </div>
            </section>
            <section class="em-card em-fields">
                <div class="apply-header">
                    <h2 id="resume-choice">Resume</h2>
                    @can('profile.own.view')
                        <a x-show="!reviewing" class="em-link" href="{{ route('candidate.resumes.index') }}">My resumes →</a>
                    @endcan
                </div>
                @if ($user->can(['profile.own.view', 'jobs.view']))
                    <div x-show="!reviewing">
                        <a class="em-link" target="_blank" rel="noopener"
                           href="{{ route('candidate.resumes.match', ['job' => 'direct-'.$job->id]) }}"
                           x-data="{ files: @js($matchFiles) }"
                           :href="$el.getAttribute('data-base') + (files[resume] ? '&resume=file-' + files[resume] : '')"
                           data-base="{{ route('candidate.resumes.match', ['job' => 'direct-'.$job->id]) }}">Match my resume ↗</a>
                    </div>
                @endif
                @if ($resumes->isNotEmpty())
                    <div class="apply-options" role="radiogroup" aria-labelledby="resume-choice">
                        @foreach ($resumes as $resume)
                            <div class="apply-document" x-show="!reviewing || resume === '{{ $resume->selectionKey() }}'">
                                <label class="em-main">
                                    <input type="radio" name="resume" x-model="resume" value="{{ $resume->selectionKey() }}" :disabled="reviewing" x-show="!reviewing">
                                    <span>
                                        <strong>{{ $resume->label }}</strong>
                                        @if ($resume->is_default)<span class="em-badge active">Default</span>@endif
                                        <small>{{ $resume->filename }} · {{ Number::fileSize($resume->size) }}</small>
                                    </span>
                                </label>
                                @include('candidate.document-actions', ['document' => $resume, 'url' => route('candidate.resumes.file', $resume)])
                            </div>
                        @endforeach
                        <label class="apply-document" x-show="!reviewing || !resume">
                            <input type="radio" name="resume" x-model="resume" value="" :disabled="reviewing" x-show="!reviewing">
                            <span x-text="reviewing ? 'No resume attached' : 'Use my experience summary only'"></span>
                        </label>
                    </div>
                    <input type="hidden" name="resume" :disabled="!reviewing" :value="resume">
                    <small x-show="resume">The employer receives a copy of the selected file. Your label and other files stay private.</small>
                @else
                    <p>You can apply with a short summary of your experience. @can('profile.own.view') To attach a file, add one in My resumes before starting. @endcan</p>
                @endif
                <label x-show="!reviewing">Relevant experience <span x-show="resume">(optional)</span>
                    <textarea name="experience" rows="4" :required="!resume" maxlength="2000" x-ref="experience"
                              placeholder="Describe your experience, skills or certifications.">{{ $field('experience') }}</textarea>
                    <small>Up to 2,000 characters. Leave out sensitive personal information.</small>
                </label>
                @can('profile.own.view')
                    <div class="em-row" x-cloak x-show="!reviewing">
                        <button type="button" class="em-btn compact" @click="$dispatch('pick-letter')">Choose saved letter</button>
                        @if ($user->can(['profile.own.update', 'jobs.view']))
                            <a class="em-link" href="{{ route('candidate.letters.create', ['job' => 'direct-'.$job->id]) }}" target="_blank" rel="noopener">Write cover letter ↗</a>
                        @endif
                    </div>
                @endcan
                <label x-show="!reviewing">Cover letter (optional)
                    <textarea name="cover_letter" rows="4" maxlength="4000" x-ref="letter"
                              placeholder="Tell the employer why you’re interested in this role.">{{ $field('cover_letter') }}</textarea>
                </label>
                <div x-cloak x-show="reviewing && $refs.experience.value.trim()">
                    <strong>Relevant experience</strong>
                    <p class="whitespace-pre-line" x-text="reviewing ? $refs.experience.value : ''"></p>
                </div>
                <div x-cloak x-show="reviewing && $refs.letter.value.trim()">
                    <strong>Cover letter</strong>
                    <p class="whitespace-pre-line" x-text="reviewing ? $refs.letter.value : ''"></p>
                </div>
            </section>
            @if ($projects->isNotEmpty())
                <section class="em-card em-fields" x-show="!reviewing || work.length">
                    <div class="apply-header">
                        <h2>Project portfolio <small x-show="!reviewing">(optional)</small></h2>
                        <span class="em-badge draft" aria-live="polite"><span x-text="work.length">0</span> of {{ PortfolioProject::APPLICATION_LIMIT }} selected</span>
                    </div>
                    <p>Link work samples for this job. Readers see current projects and photos only if your sharing settings allow it. You can remove links after applying.</p>
                    <div class="apply-options">
                        @foreach ($projects as $project)
                            <div class="apply-document" x-show="!reviewing || work.includes(@js($project->selectionKey()))">
                                <strong x-cloak x-show="reviewing" class="wrap-anywhere">{{ $project->title }}</strong>
                                <label class="em-main wrap-anywhere" x-show="!reviewing">
                                    <input type="checkbox" name="projects[]" value="{{ $project->selectionKey() }}" x-model="work"
                                        :disabled="work.length >= {{ PortfolioProject::APPLICATION_LIMIT }} && !work.includes($el.value)">
                                    <span>
                                        <strong>{{ $project->title }}</strong>
                                        <small class="block">{{ PortfolioProject::AUDIENCES[$project->visibility] }} · {{ count($project->photoIds()) }} {{ Str::plural('photo', count($project->photoIds())) }}</small>
                                    </span>
                                </label>
                            </div>
                        @endforeach
                    </div>
                </section>
            @endif
            @include('candidate.qualification-fields')
            @if ($job->application_questions)
                <section class="em-card em-fields">
                    <h2>Employer questions</h2>
                    @foreach ($job->screeningQuestions() as $index => $question)
                        @php($answer = $field('answers.'.$index))
                        <div x-data="{ answer: @js($answer) }" class="grid gap-2">
                            <label for="answer-{{ $index }}">{{ $question['prompt'] }}
                                <small>{{ $question['required'] ? 'Required' : 'Optional' }}</small>
                            </label>
                            <x-recruitment-safety :text="$question['prompt']"/>
                            <div x-show="!reviewing">
                                @if (in_array($question['type'], ['yes_no', 'choice']))
                                    <select id="answer-{{ $index }}" name="answers[{{ $index }}]" x-model="answer" @required($question['required'])>
                                        <option value="">Choose an answer</option>
                                        @foreach ($question['type'] === 'yes_no' ? ['Yes', 'No'] : $question['choices'] as $option)
                                            <option value="{{ $option }}" @selected($option === $answer)>{{ $option }}</option>
                                        @endforeach
                                    </select>
                                @elseif ($question['type'] === 'number')
                                    <input type="number" step="0.01" min="-999999999.99" max="999999999.99" id="answer-{{ $index }}" name="answers[{{ $index }}]" x-model="answer" @required($question['required']) value="{{ $answer }}">
                                @else
                                    <textarea id="answer-{{ $index }}" name="answers[{{ $index }}]" x-model="answer" @required($question['required']) rows="3" maxlength="1000">{{ $answer }}</textarea>
                                @endif
                            </div>
                            <p class="whitespace-pre-line" x-cloak x-show="reviewing" x-text="String(answer).trim() || 'Not answered'"></p>
                        </div>
                    @endforeach
                </section>
            @endif
            @include('candidate.application-checks')
            <div x-cloak x-show="reviewing" class="em-card em-fields">
                <p>You can apply once to this listing. Your professional profile, saved jobs and private tracker notes are not included.</p>
                <p>Readers who can see your shared certification badges can also see them alongside this application. You can hide badges at any time in Certifications.</p>
                <label class="em-row em-check">
                    <input type="checkbox" name="share_with_recruiter" value="1" :disabled="!reviewing">
                    <span>Allow the employer’s assigned recruiter to read this application and download any attached resume (optional). Only the current assignee gets access.</span>
                </label>
                <label class="em-row em-check">
                    <input type="checkbox" name="consent" value="1" required x-ref="consent" :disabled="!reviewing">
                    <span>I agree to share my application and any selected resume with {{ $job->is_confidential ? 'this confidential employer' : $job->publicCompanyName() }}.</span>
                </label>
            </div>
            <div class="em-row">
                <button type="submit" class="em-btn primary" x-show="!reviewing">Review application <flux:icon.arrow-right class="size-4"/></button>
                <button type="submit" class="em-btn primary" x-cloak x-show="reviewing"><flux:icon.paper-airplane class="size-4"/> Submit application</button>
                <a href="{{ $job->publicUrl() }}" class="em-btn">Cancel</a>
            </div>
        </form>
        @can('profile.own.view')
            @include('candidate.letter-picker', ['reuse' => false])
        @endcan
        @include('support.preview', ['previewId' => 'application-preview', 'previewTitle' => 'Resume preview'])
    </div>
</x-employer.layout>
