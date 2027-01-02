@php
    use App\Models\ResumeDraft;
    $config = [
        'endpoint' => route('candidate.resumes.save'), 'sourcesUrl' => route('candidate.resumes.sources'),
        'libraryUrl' => route('candidate.resumes.publish'), 'selection' => $file?->selectionKey(),
        'draft' => $draft?->content, 'revision' => $draft?->revision, 'limit' => ResumeDraft::LIMIT,
        'create' => request('version') === 'new',
        'label' => $draft?->versionName() ?? ($versionCount ? 'My resume '.($versionCount + 1) : 'My resume'),
    ];
    $steps = ['Contact', 'Experience', 'Skills', 'Education', 'Accomplishments'];
    $groups = [
        1 => ['experience', 'Work experience', 'Start with your most recent role. Describe the vehicles, systems or customers you worked with.', 'Job title', 'Employer', 'role'],
        3 => ['education', 'Education & training', 'Include trade school, apprenticeships or manufacturer training. Add expected completion dates if still studying.', 'Degree or program', 'School or provider', 'program'],
        4 => ['accomplishments', 'Accomplishments', 'Describe what you changed and the result. Try a repair you diagnosed, fewer comebacks or a customer service win.', 'Accomplishment title', null, 'accomplishment'],
    ];
@endphp
<x-employer.layout title="Resume builder">
    <div class="resume-builder"
        x-data="resumeBuilder(@js($config))"
        @beforeunload.window="if (dirty && !deleting) { $event.preventDefault(); $event.returnValue = true }">
        <div class="em-heading">
            <div>
                <h1>Resume builder</h1>
                <p>Manage versions in <a class="em-link" href="{{ route('candidate.resumes.index') }}">My resumes</a>. Only you can see your drafts and library PDFs until you share a file.</p>
            </div>
            <div class="em-row">
                <button type="button" class="em-btn" @click="openSources" :disabled="loading"><flux:icon.arrow-down-tray class="size-4"/> Import from profile</button>
                <button type="button" class="em-btn" @click="download" :disabled="exporting">
                    <flux:icon.document-arrow-down class="size-4"/> <span x-text="exporting ? 'Preparing PDF…' : 'Download PDF'">Download PDF</span>
                </button>
                <button type="button" class="em-btn primary" @click="if (documentData()) $refs.library.showModal()" :disabled="saving || exporting || (!dirty && revision && revision === @js($file?->draft_revision))">
                    <flux:icon.folder-open class="size-4"/> {{ $file ? 'Update library PDF' : 'Save to library' }}
                </button>
            </div>
        </div>
        @if ($job)
            <section class="em-card em-row justify-between p-5" x-cloak>
                <div>
                    <div class="em-kicker">Tailoring for</div>
                    <h2>{{ $job->title }}</h2>
                    <p>Save your edits before checking this version again.</p>
                </div>
                <div class="em-row">
                    @if ($suggestions)
                        <button type="button" class="em-btn compact" :disabled="loading" @click="reviewSuggestions(@js($suggestions))">Review suggestions</button>
                    @endif
                    <a class="em-link" href="{{ route('candidate.resumes.match', ['job' => $jobKey, 'resume' => 'version-'.$draft->id]) }}">Check saved version →</a>
                </div>
            </section>
        @endif
        <noscript>Enable JavaScript to edit, preview and download your resume.</noscript>
        <div class="builder-toolbar em-card" x-cloak>
            <div class="em-row">
                <label for="version-name">Version name</label>
                <input id="version-name" maxlength="80" x-model="label" autocomplete="off" placeholder="Service advisor">
                <label for="builder-template">Template</label>
                <select id="builder-template" x-model="content.template">
                    @foreach (ResumeDraft::TEMPLATES as $key => $label)
                        <option value="{{ $key }}">{{ $label }}</option>
                    @endforeach
                </select>
                <button type="button" class="em-btn compact builder-layout-button" @click="$refs.layout.showModal()">Sections <span x-show="content.hidden.length" x-text="'(' + content.hidden.length + ' hidden)'"></span></button>
                <button class="em-link builder-toggle" type="button" @click="preview = !preview" :aria-pressed="preview" x-text="preview ? 'Edit resume' : 'Preview'"></button>
            </div>
            <div class="em-row">
                <small x-text="dirty ? 'Unsaved changes' : (revision ? (revision === @js($file?->draft_revision) ? 'PDF up to date' : 'Saved privately') : 'New draft')"></small>
                <button type="button" class="em-btn compact primary" @click="save" :disabled="saving || !dirty" x-text="saving ? 'Saving…' : 'Save draft'"></button>
            </div>
        </div>
        <div role="alert" class="message error" x-cloak x-show="error" x-text="error"></div>
        <div role="status" class="message success" x-cloak x-show="status" x-text="status"></div>

        <div class="builder-layout" :class="{ 'preview-open': preview }" x-cloak>
            <section class="em-card builder-editor" x-ref="editor" tabindex="-1" aria-label="Resume editor">
                <label class="builder-step">Section
                    <select x-model.number="step">
                        @foreach ($steps as $i => $label)
                            <option value="{{ $i }}">{{ $i + 1 }}. {{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <nav aria-label="Resume sections">
                    @foreach ($steps as $i => $label)
                        <button type="button" @click="step = {{ $i }}" :aria-current="step === {{ $i }} ? 'step' : null">{{ $label }}</button>
                    @endforeach
                </nav>
                <div class="em-fields" x-show="step === 0">
                    <div><h2>Contact & summary</h2><p>Include the details you want employers to see. City and state are enough for your location.</p></div>
                    <label>Full name<input x-model="content.name" maxlength="255" autocomplete="name"></label>
                    <label>Professional headline<input x-model="content.headline" maxlength="120" placeholder="Automotive technician · Electrical diagnostics"></label>
                    <div class="em-pair">
                        <label>Email address<input type="email" x-ref="email" x-model="content.email" maxlength="255" autocomplete="email"></label>
                        <label>Phone number<input type="tel" x-model="content.phone" maxlength="40" autocomplete="tel"></label>
                    </div>
                    <div class="em-pair">
                        <label>City and state<input x-model="content.location" maxlength="120"></label>
                        <label>Portfolio or website<input x-model="content.website" maxlength="500" inputmode="url"></label>
                    </div>
                    <label>Professional summary<textarea x-model="content.summary" rows="5" maxlength="2000" placeholder="Describe your automotive experience or training, strongest skills and the role you want."></textarea></label>
                </div>
                <div class="em-fields" x-show="step === 2">
                    <div><h2>Skills & certifications</h2><p>Focus on tools, systems and credentials relevant to the job. Check expiration dates before sharing.</p></div>
                    <label>Skills & specialties<textarea x-model="content.skills" rows="4" maxlength="4000" placeholder="Scan tools, brake repair, service writing"></textarea></label>
                    <label>Certifications<textarea x-model="content.certifications" rows="5" maxlength="6000" placeholder="List one credential per line, such as ASE A5 Brakes."></textarea></label>
                </div>
                @foreach ($groups as $i => [$key, $label, $hint, $title, $company, $item])
                    <div class="em-fields" x-show="step === {{ $i }}">
                        <div><h2>{{ $label }}</h2><p>{{ $hint }}</p></div>
                        <template x-for="(row, index) in content.{{ $key }}" :key="index">
                            <fieldset class="builder-entry">
                                <legend x-text="'{{ ucfirst($item) }} ' + (index + 1)"></legend>
                                <label>{{ $title }}<input x-model="row.title" maxlength="150"></label>
                                @if ($company)
                                    <div class="em-pair">
                                        <label>{{ $company }}<input x-model="row.company" maxlength="255"></label>
                                        <label>Dates<input x-model="row.period" maxlength="60" placeholder="2023 – Present"></label>
                                    </div>
                                @endif
                                <label>Highlights<textarea x-model="row.description" maxlength="2000" rows="4"></textarea></label>
                                <button type="button" class="em-link" @click="content.{{ $key }}.splice(index, 1)">Remove {{ $item }}</button>
                            </fieldset>
                        </template>
                        <button type="button" class="em-btn compact" @click="content.{{ $key }}.push({})" :disabled="content.{{ $key }}.length >= limit">
                            <flux:icon.plus class="size-4"/> Add {{ $item }}
                        </button>
                    </div>
                @endforeach
                <footer class="builder-footer">
                    <button type="button" class="em-link" x-show="step > 0" @click="navigate(step - 1)">Back</button>
                    <small x-text="'Step ' + (step + 1) + ' of {{ count($steps) }}'"></small>
                    <button type="button" class="em-btn compact primary" x-show="step < {{ count($steps) - 1 }}" @click="navigate(step + 1)">Next <flux:icon.arrow-right class="size-4"/></button>
                    <button type="button" class="em-btn compact primary" x-show="step === {{ count($steps) - 1 }}" @click="save" :disabled="saving || !dirty">Save draft</button>
                </footer>
            </section>

            <aside class="builder-preview" aria-label="Live preview">
                <header class="builder-footer"><strong>Live preview</strong><small>Page breaks appear in the PDF</small></header>
                <article class="resume-paper" :data-template="content.template">
                    <header>
                        <div class="paper-name" x-text="content.name || 'Your name'"></div>
                        <div class="paper-headline" x-text="content.headline"></div>
                        <div class="paper-contact" x-text="contact"></div>
                    </header>
                    <div class="paper-empty" x-show="!sections.length">Add content or turn on a section to see it here.</div>
                    <template x-for="section in sections" :key="section.label">
                        <section>
                            <h3 x-text="section.label"></h3>
                            <template x-for="(entry, i) in section.entries" :key="i">
                                <div class="paper-entry">
                                    <div class="paper-title" x-text="[entry.title, entry.period].filter(Boolean).join('  ·  ')"></div>
                                    <div class="paper-body" x-text="entry.text"></div>
                                </div>
                            </template>
                        </section>
                    </template>
                </article>
            </aside>
        </div>
        <div class="em-row version-actions" x-cloak>
            @if ($versionCount < ResumeDraft::VERSIONS)
                <a class="em-btn compact" href="{{ route('candidate.resumes.builder', ['version' => 'new']) }}">New version</a>
                <form x-show="revision" method="POST" action="{{ route('candidate.resumes.duplicate') }}">
                    @csrf
                    <input type="hidden" name="revision" :value="revision">
                    <button class="em-btn compact" :disabled="dirty || saving || exporting" :title="dirty ? 'Save your changes before duplicating' : ''">Duplicate</button>
                </form>
            @endif
            <form x-show="revision" x-cloak method="POST" action="{{ route('candidate.resumes.discard') }}" @submit="deleting = true"
                  data-confirm="Permanently delete this private draft and discard unsaved edits? Library files and applications stay unchanged.">
                @csrf
                @method('DELETE')
                <input type="hidden" name="revision" :value="revision">
                <button class="em-btn compact danger" :disabled="saving || exporting">Delete draft</button>
            </form>
        </div>
        @include('candidate.resume-builder-dialogs')
        <dialog class="account-dialog builder-sources" x-ref="sources" aria-labelledby="sources-title">
            <header>
                <h2 id="sources-title" x-text="suggesting ? 'Review suggestions' : 'Import from profile'">Import from profile</h2>
                <button type="button" aria-label="Close" @click="$refs.sources.close()"><flux:icon.x-mark class="size-5"/></button>
            </header>
            <div class="dialog-content">
                <p x-show="suggesting">Select only items you want to share. Review private details before saving. Use Sections to show any hidden sections.</p>
                <p x-show="!suggesting">Choose what to copy, including private details. Selected contact fields and summary replace your edits. Other items are added to your draft.</p>
                <p x-show="loading">Loading…</p>
                <template x-for="(choice, index) in choices" :key="index">
                    <label class="em-check">
                        <input type="checkbox" :value="index" x-model="selected">
                        <span><strong x-text="choice.label"></strong><span x-text="choice.preview"></span></span>
                    </label>
                </template>
            </div>
            <div class="message error" role="alert" x-show="importError" x-text="importError"></div>
            <footer>
                <button type="button" class="em-btn" @click="$refs.sources.close()">Cancel</button>
                <button type="button" class="em-btn primary" :disabled="!selected.length" @click="importSelected">Import selected</button>
            </footer>
        </dialog>
    </div>
</x-employer.layout>
