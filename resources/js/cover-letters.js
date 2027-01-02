const templates = {
    technician: {
        label: 'Service technician',
        opening: 'I’m interested in joining your service team. I’d welcome the opportunity to help customers understand what their vehicles need and get them back on the road safely.',
        hint: 'Describe a repair, the tests you performed and how you confirmed the fix.',
        closing: 'Thank you for considering my application. I’d be glad to discuss how I approach diagnosis and quality checks in the shop.',
    },
    advisor: {
        label: 'Service advisor',
        opening: 'I’m drawn to this role because a clear explanation of a repair can make a difficult day easier for a customer.',
        hint: 'Describe how you explained a repair, coordinated with technicians or resolved a customer concern.',
        closing: 'I’d appreciate the chance to learn more about your service drive and discuss how I could support your customers. Thank you for your time.',
    },
    sales: {
        label: 'Vehicle sales',
        opening: 'I’m interested in helping your customers find vehicles that fit their daily needs and budget.',
        hint: 'Share an example of how you learned what a customer needed and followed through after the sale.',
        closing: 'Thank you for reviewing my application. I’d welcome a conversation about your sales team and the customers you serve.',
    },
    parts: {
        label: 'Parts and inventory',
        opening: 'I’d like to join your parts team and help customers and technicians get the right parts when they need them.',
        hint: 'Describe a parts lookup, a difficult order or a change you made to improve inventory accuracy.',
        closing: 'I’d be glad to discuss how I could help keep orders accurate and repairs moving. Thank you for your consideration.',
    },
    collision: {
        label: 'Collision repair',
        opening: 'I’m interested in joining your collision repair team and helping return vehicles to their owners in safe condition.',
        hint: 'Give an example of a repair procedure or refinishing project and how you checked the finished work.',
        closing: 'Thank you for your time. I’d welcome the opportunity to discuss your shop’s repair process and quality standards.',
    },
    apprentice: {
        label: 'Apprentice or trainee',
        opening: 'I’m looking for a chance to build practical automotive skills while learning from experienced team members.',
        hint: 'Describe a class, project or hands-on task, what you learned and where you want to grow.',
        closing: 'I’d appreciate the opportunity to hear more about your training program and share my goals. Thank you for considering my application.',
    },
};

const clean = value => value?.trim() || '';
const complete = content => !!(clean(content.name) && clean(content.body));
// Native form submissions encode line endings as CRLF.
const applicationLength = text => text.replace(/\r?\n/g, '\r\n').length;

// Use the same text for preview, PDF and the editable Quick Apply copy.
function letterText(content) {
    const role = [clean(content.title), clean(content.company)].filter(Boolean).join(' · ');
    return [
        role && 'Re: ' + role,
        'Dear ' + (clean(content.recipient) || 'Hiring Manager') + ',',
        clean(content.opening), clean(content.body), clean(content.closing),
        [clean(content.signoff), clean(content.name)].filter(Boolean).join('\n'),
    ].filter(Boolean).join('\n\n');
}

async function read(url, signal) {
    const response = await fetch(url, { signal, cache: 'no-store', headers: { Accept: 'application/json' } });
    if (!response.ok) throw new Error();
    return response.json();
}

document.addEventListener('alpine:init', () => {
    Alpine.data('coverLetterBuilder', config => ({
        templates, label: config.label, revision: config.revision, id: config.id,
        saveUrl: config.saveUrl, preview: false, saving: false, exporting: false,
        status: '', error: '', saved: '',
        content: { template: '', title: '', company: '', recipient: '', name: '', email: '', opening: '', body: '', closing: '', signoff: 'Sincerely,' },
        date: new Date().toLocaleDateString('en-US', { dateStyle: 'long' }),
        init() {
            for (const key of Object.keys(this.content)) {
                if (key in config.content) this.content[key] = config.content[key] ?? '';
            }
            this.saved = this.snapshot;
            this.$watch('snapshot', () => { this.status = ''; this.error = ''; });
        },
        get snapshot() { return JSON.stringify({ label: this.label, content: this.content }); },
        get dirty() { return this.snapshot !== this.saved; },
        get text() { return letterText(this.content); },
        get words() { return this.text.split(/\s+/).length; },
        get length() { return applicationLength(this.text); },
        get complete() { return complete(this.content); },
        useTemplate() {
            const template = templates[this.content.template];
            if (!template) return;
            for (const key of ['opening', 'closing']) {
                if (!clean(this.content[key])) this.content[key] = template[key];
            }
        },
        async save() {
            if (this.saving) return;
            this.error = this.status = '';
            const snapshot = this.snapshot;
            this.saving = true;
            try {
                const response = await fetch(this.saveUrl, {
                    method: 'PUT',
                    headers: {
                        'Content-Type': 'application/json', Accept: 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    },
                    body: JSON.stringify({ ...JSON.parse(snapshot), revision: this.revision, target: config.target }),
                });
                if (response.status === 404) {
                    this.error = this.revision ? 'This draft is no longer available. Copy your edits before leaving.' : 'This job is no longer available. Copy your text to a new letter.';
                    return;
                }
                const result = await response.json();
                if ([409, 422].includes(response.status)) {
                    this.error = result.message;
                    return;
                }
                if (!response.ok || !result.revision) throw new Error();
                this.id = result.id;
                this.revision = result.revision;
                this.saveUrl = result.saveUrl;
                this.saved = snapshot;
                history.replaceState(history.state, '', result.url);
                this.status = this.dirty ? 'Earlier changes saved. Save again to keep your latest edits.' : 'Draft saved privately. Choose it in Quick Apply when you’re ready.';
            } catch {
                this.error = 'Could not save your draft. Check your connection and sign-in, then try again.';
            } finally {
                this.saving = false;
            }
        },
        async download() {
            if (this.exporting) return;
            this.status = this.error = '';
            if (!this.complete) {
                this.error = 'Add your name and relevant experience before downloading.';
                return;
            }
            this.exporting = true;
            try {
                const { coverLetterPdf } = await import('./resume-pdf');
                await coverLetterPdf({ ...this.content, text: this.text, date: this.date }).download('cover-letter.pdf');
                this.status = 'PDF ready. Downloading does not save changes to your draft.';
            } catch {
                this.error = 'Could not create the PDF. Check your connection and try again.';
            } finally {
                this.exporting = false;
            }
        },
    }));

    Alpine.data('letterPicker', (url, reuse, job) => ({
        reuse, letters: [], source: null, selectedId: '', section: 'body', paragraph: '',
        loading: false, problem: '', replacing: false, request: null,
        get paragraphs() {
            return clean(this.source?.content[this.section]).split(/\r?\n\s*\r?\n/).filter(Boolean);
        },
        get excerpt() {
            if (!this.source) return '';
            if (!reuse) return letterText(this.source.content);
            return this.paragraph === '' ? clean(this.source.content[this.section]) : this.paragraphs[this.paragraph];
        },
        get differentJob() {
            if (!job || !this.source) return false;
            const { target, content } = this.source;
            return (target && target !== job.key) || ['title', 'company'].some(key =>
                clean(content[key]) && clean(content[key]).toLowerCase() !== clean(job[key]).toLowerCase()
            );
        },
        get ready() { return reuse || (this.source && complete(this.source.content)); },
        get tooLong() { return !reuse && applicationLength(this.excerpt) > 4000; },
        clearPicker() {
            this.request?.abort();
            this.source = null;
            this.letters = [];
            this.selectedId = this.problem = '';
            this.section = 'body';
        },
        async openPicker() {
            this.clearPicker();
            this.replacing = !reuse && !!this.$refs.letter.value.trim();
            this.$root.showModal();
            await this.loadLetter();
        },
        async loadLetter(id) {
            this.source = null;
            this.paragraph = '';
            this.problem = '';
            if (id === '') return;
            this.loading = true;
            this.request?.abort();
            this.request = new AbortController();
            const signal = this.request.signal;
            try {
                if (id) {
                    this.source = await read(this.letters.find(item => String(item.id) === id).url, signal);
                } else {
                    const items = await read(url, signal);
                    this.letters = items.filter(item => !reuse || item.id !== this.id);
                }
            } catch {
                if (!signal.aborted) this.problem = 'Could not load this selection. Close and reopen to refresh your drafts.';
            } finally {
                if (!signal.aborted) this.loading = false;
            }
        },
        insert() {
            if (!this.excerpt || !this.ready || this.tooLong || this.loading) return;
            if (reuse) {
                const field = this.section;
                const value = [clean(this.content[field]), this.excerpt].filter(Boolean).join('\n\n');
                if (value.length > { opening: 1500, body: 4000, closing: 1000 }[field]) {
                    this.problem = 'This would exceed the section length. Shorten the text first.';
                    return;
                }
                this.content[field] = value;
            } else {
                const letter = this.$refs.letter;
                letter.value = this.excerpt;
                letter.dispatchEvent(new Event('input', { bubbles: true }));
            }
            this.$root.close();
            if (!reuse) this.$nextTick(() => this.$refs.letter.focus());
        },
    }));
});
