const dialog = document.getElementById('job-report');

if (dialog?.showModal) {
    const form = dialog.querySelector('form');
    const submit = form.querySelector('[type="submit"]');

    function notify(message, error = false) {
        window.dispatchEvent(new CustomEvent('board-toast', {detail: {message, error}}));
    }

    function showErrors(errors = {}) {
        for (const name of ['reason', 'details']) {
            const message = errors[name]?.[0] ?? '';
            form.querySelector('#' + name + '-error').textContent = message;
            form.elements[name].setAttribute('aria-invalid', String(!!message));
        }
        form.querySelector('[aria-invalid="true"]')?.focus();
    }

    document.addEventListener('click', (event) => {
        const link = event.target.closest('a[data-report-job]');
        if (!link || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;

        event.preventDefault();
        form.reset();
        showErrors();
        form.action = link.href;
        dialog.querySelector('#report-job-title').textContent = link.dataset.reportJob;
        dialog.showModal();
    });

    dialog.addEventListener('click', (event) => {
        if (!submit.disabled && (event.target === dialog || event.target.closest('[data-cancel]'))) dialog.close();
    });
    dialog.addEventListener('cancel', (event) => {
        if (submit.disabled) event.preventDefault();
    });
    dialog.addEventListener('close', () => dialog.querySelector('.portal-toast')?.remove());

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (submit.disabled) return;

        showErrors();
        form.querySelectorAll('button').forEach(button => button.disabled = true);
        submit.textContent = 'Sending…';
        try {
            const response = await fetch(form.action, {
                method: 'POST',
                body: new URLSearchParams(new FormData(form)),
                headers: {Accept: 'application/json'},
                signal: AbortSignal.timeout(15000),
            });
            if (response.status === 422) {
                showErrors((await response.json()).errors);
                return;
            }
            if (!response.ok) {
                const message = {
                    404: 'This job is no longer available.',
                    419: 'Your session expired. Refresh this page and try again.',
                    429: 'Please wait a minute before sending another report.',
                }[response.status];
                notify(message ?? 'Could not send your report. Please try again.', true);
                return;
            }
            const {message} = await response.json();
            dialog.close();
            notify(message);
        } catch {
            notify('Could not send your report. Please try again.', true);
        } finally {
            form.querySelectorAll('button').forEach(button => button.disabled = false);
            submit.textContent = 'Send report';
        }
    });
}
