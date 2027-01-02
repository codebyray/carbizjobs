const join = (values, separator = '  ·  ') => values.map(value => value?.trim()).filter(Boolean).join(separator);
const headings = {
    summary: 'Professional summary', skills: 'Skills & specialties', certifications: 'Certifications',
    experience: 'Work experience', education: 'Education & training', accomplishments: 'Accomplishments',
};

// Both renderers consume the same plain text, in reading order.
export function resumeSections(content) {
    return content.order.filter(field => !content.hidden.includes(field)).map(field => {
        const label = headings[field];
        const value = content[field];
        const entries = Array.isArray(value)
            ? value.map(row => ({ title: join([row.title, row.company], ' — '), period: row.period?.trim(), text: row.description?.trim() }))
            : [{ text: value?.trim() }];
        return { label, entries: entries.filter(entry => entry.title || entry.period || entry.text) };
    }).filter(section => section.entries.length);
}

const sourceLabels = {
    name: 'Name', email: 'Email', headline: 'Professional headline', location: 'Location', website: 'Website',
    ...headings,
};

function sourceChoices(sources) {
    return Object.entries(sources).flatMap(([field, records]) => {
        const values = Array.isArray(records) ? records : [records];
        return values.filter(Boolean).map(value => ({
            field, label: sourceLabels[field], value,
            preview: typeof value === 'string' ? value : join([value.title, value.company, value.period, value.description]),
        }));
    });
}

document.addEventListener('alpine:init', () => {
    Alpine.data('resumeBuilder', ({ endpoint, sourcesUrl, draft, revision, limit, label, create, libraryUrl, selection }) => ({
        content: {
            template: 'modern', experience: [], education: [], accomplishments: [],
            order: Object.keys(headings), hidden: [], ...draft,
        },
        headings, label, makeDefault: false,
        revision, limit,
        step: 0, preview: false, saving: false, exporting: false, deleting: false,
        saved: '', status: '', error: '', choices: [], selected: [], loading: false, importError: '',
        init() {
            // PHP encodes an empty entry as []. Make it an object before binding named fields.
            for (const field of ['experience', 'education', 'accomplishments']) {
                this.content[field] = this.content[field].map(row => ({ ...row }));
            }
            this.saved = this.snapshot;
            this.$watch('snapshot', () => {
                this.error = '';
                this.status = '';
            });
        },
        get snapshot() {
            return JSON.stringify({ label: this.label, content: this.content });
        },
        get dirty() {
            return this.saved !== this.snapshot;
        },
        move(index, delta) {
            const list = [...this.content.order];
            const target = index + delta;
            if (target < 0 || target >= list.length) return;
            [list[index], list[target]] = [list[target], list[index]];
            this.content.order = list;
        },
        get sections() {
            return resumeSections(this.content);
        },
        get contact() {
            const { location, email, phone, website } = this.content;
            return join([location, email, phone, website]);
        },
        navigate(step) {
            this.step = step;
            this.preview = false;
            this.$nextTick(() => this.$refs.editor.focus());
        },
        suggesting: false,
        reviewSuggestions(sources) {
            if (this.loading) return;
            this.suggesting = true;
            this.choices = sourceChoices(sources);
            this.selected = [];
            this.importError = '';
            this.$refs.sources.showModal();
        },
        async openSources() {
            this.suggesting = false;
            this.choices = [];
            this.selected = [];
            this.loading = true;
            this.importError = '';
            this.$refs.sources.showModal();
            try {
                const response = await fetch(sourcesUrl, { headers: { Accept: 'application/json' }, cache: 'no-store' });
                if (!response.ok) throw new Error();
                this.choices = sourceChoices(await response.json());
            } catch {
                this.importError = 'Could not load your profile. Close this window and try again.';
            } finally {
                this.loading = false;
            }
        },
        importSelected() {
            const next = JSON.parse(JSON.stringify(this.content));
            for (const index of this.selected) {
                const { field, value, label } = this.choices[index];
                if (Array.isArray(next[field])) {
                    if (this.suggesting && next[field].some(item => item.title === value.title && item.description === value.description)) continue;
                    if (next[field].length >= limit) {
                        this.importError = label + ' allows up to ' + limit + ' entries. Select fewer items.';
                        return;
                    }
                    next[field].push({ ...value });
                } else if (field === 'skills' || field === 'certifications') {
                    const separator = field === 'skills' ? ', ' : '\n';
                    const lines = (next[field] || '').split(field === 'skills' ? /[,\n]/ : /\n/).map(s => s.trim()).filter(Boolean);
                    next[field] = [...new Set([...lines, value])].join(separator);
                    if (next[field].length > (field === 'skills' ? 4000 : 6000)) {
                        this.importError = label + ' is too long. Select fewer items.';
                        return;
                    }
                } else {
                    next[field] = value;
                }
            }
            this.content = next;
            this.$refs.sources.close();
            this.$nextTick(() => { this.status = 'Selection copied. Review your draft before saving.'; });
        },
        async save() {
            if (this.saving) return;
            this.saving = true;
            this.error = '';
            this.status = '';
            const snapshot = this.snapshot;
            try {
                const response = await fetch(endpoint, {
                    method: 'PUT',
                    headers: {
                        'Content-Type': 'application/json', Accept: 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    },
                    body: JSON.stringify({ revision: this.revision, create, ...JSON.parse(snapshot) }),
                });
                const data = await response.json();
                if (response.status === 409 || response.status === 422) {
                    this.error = data.errors?.['content.email'] ? 'Check your email address in Contact.' : data.message;
                    return;
                }
                if (!response.ok || !data.revision) throw new Error();
                this.revision = data.revision;
                const url = new URL(data.url, location.href);
                const job = new URL(location.href).searchParams.get('job');
                if (job) url.searchParams.set('job', job);
                history.replaceState(history.state, '', url);
                this.saved = snapshot;
                this.status = this.dirty ? 'Earlier edits saved. Save again to keep your latest changes.' : 'Draft saved privately.';
                return !this.dirty;
            } catch {
                this.error = 'Could not save. Check your connection and sign-in, then try again.';
            } finally {
                this.saving = false;
            }
        },
        documentData() {
            this.error = '';
            this.status = '';
            if (!this.content.name?.trim() || !this.sections.length) {
                this.error = 'Add your name and at least one visible resume section before creating a PDF.';
                return;
            }
            if (!this.$refs.email.validity.valid) {
                this.error = 'Check your email address in Contact.';
                return;
            }
            const { template, name, headline } = this.content;
            return { template, name, headline, contact: this.contact, sections: this.sections };
        },
        async publish() {
            if (this.saving || this.exporting) return;
            const data = this.documentData();
            if (!data) return;
            this.exporting = true;
            try {
                if ((this.dirty || !this.revision) && !await this.save()) return;
                this.status = '';
                const { resumePdf } = await import('./resume-pdf');
                const body = new FormData();
                body.append('file', await resumePdf(data).getBlob(), 'resume.pdf');
                body.append('revision', this.revision);
                body.append('selection', selection || '');
                if (this.makeDefault) body.append('default', '1');
                const response = await fetch(libraryUrl, {
                    method: 'POST', body,
                    headers: {
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    },
                });
                const result = await response.json();
                if (response.status === 422) {
                    this.error = result.message;
                    return;
                }
                if (!response.ok || !result.url) throw new Error();
                window.location.assign(result.url);
            } catch {
                this.error = 'Could not save the PDF to your library. Check My resumes before trying again.';
            } finally {
                this.exporting = false;
                this.$refs.library.close();
            }
        },
        async download() {
            if (this.exporting) return;
            const data = this.documentData();
            if (!data) return;
            this.exporting = true;
            try {
                const { resumePdf } = await import('./resume-pdf');
                await resumePdf(data).download('resume.pdf');
                this.status = 'PDF ready. Use Save to library to make it available for applications.';
            } catch {
                this.error = 'Could not create the PDF. Check your connection and try again.';
            } finally {
                this.exporting = false;
            }
        },
    }));
});
