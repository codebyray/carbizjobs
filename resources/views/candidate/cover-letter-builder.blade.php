<x-employer.layout title="Cover letter builder">
    <div class="resume-builder letter-builder" x-data="coverLetterBuilder(@js($config))"
        @beforeunload.window="if (dirty) { $event.preventDefault(); $event.returnValue = true }">
        <a class="em-link" href="{{ route('candidate.letters.index') }}">← Cover letters</a>
        <div class="em-heading">
            <div>
                <h1>Cover letter builder</h1>
                <p>Write in your own words. Only you can see this draft.</p>
            </div>
            <div class="em-row" x-cloak>
                <button type="button" class="em-btn" @click="download" :disabled="exporting">
                    <flux:icon.arrow-down-tray class="size-4"/> Download PDF
                </button>
                <button type="button" class="em-btn primary" @click="save" :disabled="saving || (revision && !dirty)">
                    <flux:icon.check class="size-4"/> <span x-text="saving ? 'Saving…' : 'Save draft'"></span>
                </button>
            </div>
        </div>
        <noscript>Enable JavaScript to edit and download your cover letter.</noscript>
        @if ($copy)
            <p class="message">This is a new copy. Check the employer, position and greeting before using it.</p>
        @elseif ($config['target'] && ! $job)
            <p class="message">The original listing is unavailable. You can still edit or download your letter.</p>
        @endif
        <div class="builder-toolbar em-card" x-cloak>
            <div class="em-row">
                <label for="letter-label">Draft name</label>
                <input id="letter-label" maxlength="100" x-model="label" autocomplete="off">
                <small x-text="dirty ? 'Unsaved changes' : (revision ? 'Saved privately' : 'New draft')"></small>
            </div>
            <div class="em-row">
                @if ($job)
                    <a class="em-link" href="{{ $job->publicUrl() }}" target="_blank" rel="noopener">View listing ↗</a>
                    @if ($job instanceof \App\Models\JobListing && $job->acceptsOnSite() && auth()->user()->can(['applications.own.view', 'applications.own.create']))
                        <a class="em-btn compact" x-show="revision && !dirty && complete && length <= 4000"
                           href="{{ route('candidate.submissions.create', $job) }}">Open Quick Apply →</a>
                    @endif
                @endif
                <button type="button" class="em-link builder-toggle" @click="preview = !preview" :aria-pressed="preview" x-text="preview ? 'Edit letter' : 'Preview'"></button>
            </div>
        </div>
        <div x-cloak class="message error" role="alert" x-show="error" x-text="error"></div>
        <div x-cloak class="message" role="status" x-show="status" x-text="status"></div>
        <div class="builder-layout" :class="{ 'preview-open': preview }" x-cloak>
            <div class="builder-editor">
                <section class="em-card em-fields">
                    <h2>Job and employer</h2>
                    <div class="em-pair">
                        <label>Job title<input maxlength="255" x-model="content.title" placeholder="Automotive technician"></label>
                        <label>Company<input maxlength="255" x-model="content.company" placeholder="Optional"></label>
                    </div>
                    <label>Address the letter to<input maxlength="150" x-model="content.recipient" placeholder="Hiring Manager"></label>
                    <div class="em-pair">
                        <label>Your name<input maxlength="255" x-model="content.name" autocomplete="name"></label>
                        <label>Email for PDF (optional)<input type="email" maxlength="255" x-model="content.email" autocomplete="email"></label>
                    </div>
                </section>
                <section class="em-card em-fields">
                    <div class="em-row justify-between">
                        <h2>Your letter</h2>
                        <button type="button" class="em-btn compact" @click="$dispatch('pick-letter')">Reuse a paragraph</button>
                    </div>
                    <div class="letter-template">
                        <label>Automotive template
                            <select x-model="content.template" id="letter-template">
                                <option value="">Write from scratch</option>
                                <template x-for="(item, key) in templates" :key="key">
                                    <option :value="key" x-text="item.label"></option>
                                </template>
                            </select>
                        </label>
                        <div x-show="content.template">
                            <p x-text="templates[content.template]?.hint"></p>
                            <button type="button" class="em-btn compact mt-3" @click="useTemplate"
                                :disabled="!!(content.opening.trim() && content.closing.trim())">Fill empty opening and closing</button>
                        </div>
                    </div>
                    <label>Opening
                        <textarea rows="3" maxlength="1500" x-model="content.opening" placeholder="What drew you to this position?"></textarea>
                    </label>
                    <label>Relevant experience
                        <textarea rows="7" maxlength="4000" x-model="content.body" :placeholder="templates[content.template]?.hint || 'Describe a specific challenge, what you did and the result.'"></textarea>
                    </label>
                    <label>Closing
                        <textarea rows="3" maxlength="1000" x-model="content.closing" placeholder="Thank the reader and invite a conversation."></textarea>
                    </label>
                    <label>Sign-off<input maxlength="80" x-model="content.signoff" placeholder="Sincerely,"></label>
                    <div class="em-row justify-between">
                        <small x-text="length + ' / 4,000 characters for Quick Apply'"></small>
                        <button type="button" class="em-btn primary" @click="save" :disabled="saving || (revision && !dirty)">Save draft</button>
                    </div>
                    <p x-show="error" class="message error" x-text="error"></p>
                    <p x-show="status" x-text="status"></p>
                    <p x-show="length > 4000" role="alert">Shorten your letter for Quick Apply. You can still save it or download a PDF.</p>
                </section>
            </div>
            <aside class="builder-preview" aria-label="Live preview">
                <div class="builder-footer"><strong>Live preview</strong><small x-text="words + ' words'"></small></div>
                <div class="resume-paper">
                    <header>
                        <div class="paper-name" x-text="content.name || 'Your name'"></div>
                        <div class="paper-contact" x-text="content.email"></div>
                    </header>
                    <div class="paper-contact mt-5" x-text="date"></div>
                    <div class="paper-body mt-5" x-text="text"></div>
                </div>
                <p class="mt-3 text-sm">The heading and date appear only in the PDF. Quick Apply copies the letter text for you to review.</p>
            </aside>
        </div>
        @include('candidate.letter-picker', ['reuse' => true])
    </div>
</x-employer.layout>
