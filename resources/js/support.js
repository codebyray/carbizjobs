// Each draft owns its file input. Switching to an internal note never moves reply files.
const drafts = new WeakMap();

document.addEventListener('change', (event) => {
    const input = event.target;
    if (!input.matches('[data-ticket-upload] input[type=file]')) return;
    const files = drafts.get(input) ?? [];
    for (const file of input.files) {
        if (!files.some(other => other.name === file.name && other.size === file.size && other.lastModified === file.lastModified)) {
            files.push(file);
        }
    }
    updateAttachments(input, files);
});

function updateAttachments(input, files) {
    drafts.set(input, files);
    const selected = new DataTransfer();
    for (const file of files) selected.items.add(file);
    input.files = selected.files;
    const list = input.closest('[data-ticket-upload]').querySelector('ul');
    const problem = files.length > 5 ? 'Choose up to five files.'
        : files.some(file => file.size > 20 * 1024 * 1024) ? 'Each file must be 20 MB or smaller.' : '';
    input.setCustomValidity(problem);
    list.replaceChildren();
    for (const [index, file] of files.entries()) {
        const item = document.createElement('li');
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'em-btn compact danger';
        button.textContent = 'Remove';
        button.setAttribute('aria-label', 'Remove ' + file.name);
        button.addEventListener('click', () => {
            updateAttachments(input, files.filter((_, i) => i !== index));
        });
        item.append(file.name, button);
        list.append(item);
    }
    if (problem) input.reportValidity();
}

document.addEventListener('submit', event => {
    const form = event.target;
    if (!form.matches('[data-ticket-form]') || event.defaultPrevented) return;
    if (form.hasAttribute('aria-busy')) {
        event.preventDefault();
        return;
    }
    const attachments = form.querySelector('input[type="file"][name="attachments[]"]');
    if (attachments) {
        form.enctype = attachments.files.length ? 'multipart/form-data' : 'application/x-www-form-urlencoded';
        if (!attachments.files.length) {
            form.addEventListener('formdata', ({formData}) => {
                if (!attachments.files.length) formData.delete(attachments.name);
            }, {once: true});
        }
    }
    form.setAttribute('aria-busy', 'true');
});
window.addEventListener('pageshow', () => {
    document.querySelectorAll('[data-ticket-form]').forEach(form => form.removeAttribute('aria-busy'));
});

document.addEventListener('alpine:init', () => {
    Alpine.data('supportLookup', endpoint => ({
        open: false, matches: [], term: '', message: '', busy: false, version: 0,
        clear() {
            this.version++;
            this.matches = [];
            this.message = '';
            this.busy = false;
        },
        async search() {
            this.clear();
            const version = this.version;
            this.busy = true;
            this.message = 'Searching…';
            try {
                const url = new URL(endpoint);
                url.searchParams.set('q', this.term);
                const response = await fetch(url, {headers: {Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest'}});
                if (!response.ok) throw new Error();
                const records = await response.json();
                if (version !== this.version) return;
                this.matches = records;
                this.message = records.length ? 'Choose a record to link.' : 'No matching records.';
            } catch {
                if (version === this.version) this.message = 'Unable to search. Check your access and try again.';
            } finally {
                if (version === this.version) this.busy = false;
            }
        },
    }));
});

document.addEventListener('change', event => {
    const picker = event.target;
    if (picker.matches('[data-reply-picker]')) {
        picker.form.querySelector('[data-insert-reply]').disabled = !picker.value;
    }
});

document.addEventListener('click', event => {
    const insert = event.target.closest('[data-insert-reply]');
    if (!insert) return;
    const form = insert.form;
    const picker = form.querySelector('[data-reply-picker]');
    const body = form.querySelector('textarea');
    const status = form.querySelector('[data-draft-status]');
    const draft = picker.selectedOptions[0]?.dataset.draft;
    if (!draft) return;
    const addition = (body.value.trim() ? '\n\n' : '') + draft;
    status.hidden = false;
    if (body.value.length + addition.length > body.maxLength) {
        status.textContent = 'Shorten your message before inserting this reply.';
        return;
    }
    body.value += addition;
    body.focus();
    body.setSelectionRange(body.value.length, body.value.length);
    picker.value = '';
    insert.disabled = true;
    status.textContent = 'Draft inserted. Review the message before sending.';
});

// Ticket attachments and candidate resumes share one private viewer per page.
document.addEventListener('click', event => {
    const button = event.target.closest('[data-preview][aria-controls]');
    if (!button) return;
    const dialog = document.getElementById(button.getAttribute('aria-controls'));
    if (!dialog?.matches('dialog.support-preview')) return;
    const viewer = dialog.querySelector('.support-viewer');
    const {name, size, mime, preview} = button.dataset;
    dialog.querySelector('#preview-name').textContent = name;
    dialog.querySelector('#preview-details').textContent = size + ' · ' + (mime === 'text/plain' ? 'Text preview' : mime);
    dialog.querySelector('a[download]').href = button.dataset.download ?? button.closest('.support-file').querySelector('a[download]').href;
    const pdf = mime === 'application/pdf';
    const unavailable = () => {
        viewer.textContent = 'Preview unavailable. Download the original to view this file.';
    };
    if (mime === 'text/plain') {
        const page = document.createElement('div');
        page.className = 'support-text-preview';
        page.textContent = 'Loading preview…';
        viewer.replaceChildren(page);
        fetch(preview, {mode: 'same-origin', redirect: 'error', cache: 'no-store'})
            .then(response => {
                if (!response.ok || !response.headers.get('Content-Type')?.startsWith('text/plain')) throw new Error();
                return response.text();
            })
            .then(text => { page.textContent = text; })
            .catch(() => { if (viewer.contains(page)) unavailable(); });
    } else if (pdf && navigator.pdfViewerEnabled === false) {
        unavailable();
    } else {
        const media = document.createElement(pdf ? 'iframe' : 'img');
        if (pdf) media.title = name;
        else media.alt = name;
        media.onerror = () => { if (viewer.contains(media)) unavailable(); };
        media.src = preview;
        viewer.replaceChildren(media);
    }
    dialog.addEventListener('close', () => viewer.replaceChildren(), {once: true});
    dialog.showModal();
});
