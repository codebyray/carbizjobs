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
    form.setAttribute('aria-busy', 'true');
});
window.addEventListener('pageshow', () => {
    document.querySelectorAll('[data-ticket-form]').forEach(form => form.removeAttribute('aria-busy'));
});
