// Delegation keeps the footer action working after a Livewire search.
document.addEventListener('click', (event) => {
    const trigger = event.target.closest('[data-feedback-open]');
    if (!trigger) return;
    const dialog = document.querySelector('#feedback-dialog');
    if (!dialog) return;
    dialog.showModal();
    if (trigger.dataset.feedbackOpen === 'idea') {
        dialog.querySelector('input[value="idea"]')?.click();
    }
});

const dialog = document.querySelector('#feedback-dialog');
if (dialog) {
    const form = dialog.querySelector('form');
    const submit = form.querySelector('[type=submit]');
    const close = form.querySelector('[data-feedback-close]');
    close.addEventListener('click', () => dialog.close());
    dialog.addEventListener('cancel', event => {
        if (submit?.disabled) event.preventDefault();
    });
    dialog.addEventListener('close', () => dialog.querySelector('.portal-toast')?.remove());

    function toast(message, error = false) {
        const template = dialog.querySelector(error ? '[data-feedback-error]' : '[data-feedback-success]');
        const notification = template.content.firstElementChild.cloneNode(true);
        notification.querySelector('[data-toast-text]').textContent = message;
        document.querySelectorAll('.portal-toast').forEach(item => item.remove());
        (error ? dialog : document.body).append(notification);
    }

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (!submit || submit.disabled) return;
        const files = form.querySelector('input[type=file]').files;
        if (files.length > 5 || [...files].some(file => file.size > 5 * 1024 * 1024)) {
            toast('Choose up to five screenshots, 5 MB each.', true);
            return;
        }
        submit.disabled = close.disabled = true;
        form.setAttribute('aria-busy', 'true');
        try {
            const data = new FormData(form);
            if (!files.length) data.delete('screenshots[]');
            const response = await fetch(form.action, {
                method: 'POST', body: files.length ? data : new URLSearchParams(data), headers: {Accept: 'application/json'},
                signal: AbortSignal.timeout(60000),
            });
            if (!response.ok) {
                const errors = {
                    403: 'Verify your email before sending feedback.',
                    413: 'The upload is too large. Try fewer images.',
                    419: 'Your session expired. Refresh the page and try again.',
                    429: 'Too many requests. Please try again later.',
                };
                const validation = response.status === 422 ? (await response.json()).errors : {};
                toast(Object.values(validation).flat()[0] ?? errors[response.status] ?? 'Could not send feedback. Please try again.', true);
                return;
            }
            const {message} = await response.json();
            dialog.close();
            form.reset();
            toast(message);
        } catch {
            toast('Unable to confirm delivery. Check your requests or email before trying again.', true);
        } finally {
            submit.disabled = close.disabled = false;
            form.removeAttribute('aria-busy');
        }
    });
}
