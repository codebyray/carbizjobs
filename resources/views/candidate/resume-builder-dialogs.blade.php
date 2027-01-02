<dialog class="account-dialog builder-sections" x-ref="layout" aria-labelledby="layout-title">
    <header>
        <h2 id="layout-title">Resume sections</h2>
        <button type="button" aria-label="Close" @click="$refs.layout.close()"><flux:icon.x-mark class="size-5"/></button>
    </header>
    <div class="dialog-content">
        <p>Name and contact details stay at the top. Uncheck a section to hide it from the preview and PDF. Your entries stay in this draft.</p>
        <ol>
            <template x-for="(field, i) in content.order" :key="field">
                <li :data-section="field">
                    <label class="em-check">
                        <input type="checkbox" :checked="!content.hidden.includes(field)"
                            @change="content.hidden = $event.target.checked ? content.hidden.filter(item => item !== field) : [...content.hidden, field]">
                        <span x-text="headings[field]"></span>
                    </label>
                    <button type="button" class="em-btn compact" :aria-label="'Move ' + headings[field] + ' up'" @click="move(i, -1)" :disabled="i === 0">
                        <flux:icon.arrow-up class="size-4"/>
                    </button>
                    <button type="button" class="em-btn compact" :aria-label="'Move ' + headings[field] + ' down'" @click="move(i, 1)" :disabled="i === content.order.length - 1">
                        <flux:icon.arrow-down class="size-4"/>
                    </button>
                </li>
            </template>
        </ol>
        <button type="button" class="em-link" @click="content.order = Object.keys(headings); content.hidden = []">Restore default layout</button>
    </div>
    <footer>
        <button type="button" class="em-btn primary" @click="$refs.layout.close()">Done</button>
    </footer>
</dialog>

<dialog class="account-dialog builder-library" x-ref="library" aria-labelledby="library-action" @cancel="if (exporting) $event.preventDefault()">
    <header>
        <h2 id="library-action">{{ $file ? 'Update library PDF' : 'Save to library' }}</h2>
    </header>
    <div class="dialog-content">
        <strong x-text="label"></strong>
        @if (! $file && $fileCount >= \App\Models\CandidateResume::LIMIT)
            <p>Your library is full. Remove an unused file in <a class="em-link" href="{{ route('candidate.resumes.index') }}">My resumes</a> to make room. You can still save the draft or download a PDF.</p>
        @else
            <p>This saves your edits and creates a private PDF with the visible sections. You choose when to share it on applications.</p>
            @if ($file)
                <p>Replacing <strong>{{ $file->label }}</strong> ends access through existing general applications. Quick Apply keeps the copy you sent. Duplicate the version first to keep both PDFs.</p>
            @endif
            @if ($file?->is_default || ! $fileCount)
                <p>This will be your default resume.</p>
            @else
                <label class="em-check"><input type="checkbox" x-model="makeDefault" :disabled="exporting"> Make this my default resume</label>
            @endif
        @endif
    </div>
    <footer>
        <button type="button" class="em-btn" @click="$refs.library.close()" :disabled="exporting">Cancel</button>
        @if ($file || $fileCount < \App\Models\CandidateResume::LIMIT)
            <button type="button" class="em-btn primary" @click="publish" :disabled="saving || exporting">
                <span x-show="!exporting">{{ $file ? 'Replace PDF' : 'Save PDF' }}</span>
                <span x-show="exporting">Saving…</span>
            </button>
        @endif
    </footer>
</dialog>
