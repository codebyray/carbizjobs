@php
    $applicationJob = $reuse ? null : [
        'key' => 'direct-'.$job->id, 'title' => $job->title,
        'company' => $job->is_confidential ? '' : $job->publicCompanyName(),
    ];
@endphp
<dialog class="account-dialog builder-sources letter-picker" aria-labelledby="pick-letter-title"
    x-data="letterPicker(@js(route('candidate.letters.library')), @js($reuse), @js($applicationJob))"
    @pick-letter.window="openPicker()" @close="clearPicker()">
    <header>
        <h2 id="pick-letter-title">{{ $reuse ? 'Reuse a paragraph' : 'Choose a saved letter' }}</h2>
        <button type="button" aria-label="Close" @click="$root.close()"><flux:icon.x-mark class="size-5"/></button>
    </header>
    <div class="dialog-content">
        <p role="status" x-show="loading">Loading drafts…</p>
        <p role="alert" x-show="problem" x-text="problem"></p>
        <p x-show="!loading && !problem && !letters.length">No saved letters available. Save a draft in the cover letter builder first.</p>
        <label x-show="letters.length">Saved letter
            <select x-model="selectedId" @change="loadLetter($event.target.value)" :disabled="loading">
                <option value="">Choose a draft</option>
                <template x-for="item in letters" :key="item.id">
                    <option :value="item.id" x-text="item.label"></option>
                </template>
            </select>
        </label>
        @if ($reuse)
            <label x-show="source">Section to append
                <select x-model="section" @change="paragraph = ''; problem = ''">
                    <option value="body">Relevant experience</option>
                    <option value="opening">Opening</option>
                    <option value="closing">Closing</option>
                </select>
            </label>
            <label x-show="paragraphs.length > 1">Text to reuse
                <select x-model="paragraph" @change="problem = ''">
                    <option value="">Entire section</option>
                    <template x-for="(part, index) in paragraphs" :key="index">
                        <option :value="index" x-text="'Paragraph ' + (index + 1)"></option>
                    </template>
                </select>
            </label>
            <p x-show="source && !excerpt">This section is empty.</p>
        @else
            <p x-show="source && differentJob" class="message">This draft may be for another job. Check the employer and role carefully.</p>
            <p x-show="source && !ready">Add your name and relevant experience in the builder before using this letter.</p>
            <p x-show="source && tooLong">This letter exceeds the 4,000 character limit. Shorten it in the builder first.</p>
            <p x-show="source && replacing">Using this draft will replace the cover letter text in your application.</p>
        @endif
        <div class="letter-excerpt" x-show="excerpt" x-text="excerpt"></div>
    </div>
    <footer>
        <button type="button" class="em-btn" @click="$root.close()">Cancel</button>
        <button type="button" class="em-btn primary" :disabled="!excerpt || !ready || tooLong || loading" @click="insert"
            x-text="reuse ? 'Append to section' : (replacing ? 'Replace letter text' : 'Use this letter')"></button>
    </footer>
</dialog>
