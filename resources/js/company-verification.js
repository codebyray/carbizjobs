import { statusToast } from './portal-status';

function setupVerification() {
    const dialog = document.getElementById('company-verification');
    if (!dialog || dialog.dataset.ready) return;
    dialog.dataset.ready = 'true';
    const panel = dialog.querySelector('[data-verification-content]');
    let opener;
    let pending;

    function show() {
        const header = panel.querySelector('[data-verify-state]');
        if (!header) return;
        const label = opener?.querySelector('[data-verify-label]');
        if (label) label.textContent = header.dataset.verifyState;
        if (!dialog.open) dialog.showModal();
        dialog.scrollTop = 0;
        dialog.querySelector('[data-close-verification]').focus({preventScroll: true});
        if (header.dataset.notice) statusToast(header.dataset.notice);
    }

    async function load(url, form = null) {
        if (pending) return;
        const controller = new AbortController();
        pending = controller;
        const source = form || opener;
        source?.setAttribute('aria-busy', 'true');
        if (form) form.inert = true;
        try {
            const body = form ? new FormData(form) : null;
            const upload = form?.querySelector('input[type=file]')?.files.length;
            if (!upload) body?.delete('file');
            const response = await fetch(url, {
                method: form ? 'POST' : 'GET',
                body: body && !upload ? new URLSearchParams(body) : body,
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-Verification-Dialog': '1' },
                signal: AbortSignal.any([controller.signal, AbortSignal.timeout(30000)]),
            });
            if (response.status === 422) {
                const data = await response.json();
                statusToast(Object.values(data.errors ?? {}).flat()[0] || data.message, true);
                return;
            }
            if (!response.ok) {
                statusToast(response.status === 429 ? 'Please wait before trying again.' : 'Verification unavailable. Refresh Companies and try again.', true);
                return;
            }
            const template = document.createElement('template');
            template.innerHTML = await response.text();
            if (!template.content.querySelector('[data-verify-state]')) throw new Error();
            if (controller.signal.aborted) return;
            panel.replaceChildren(template.content);
            show();
        } catch {
            if (!controller.signal.aborted) statusToast('Could not load the verification status. Reopen it before retrying.', true);
        } finally {
            source?.removeAttribute('aria-busy');
            if (form) form.inert = false;
            if (pending === controller) pending = null;
        }
    }

    for (const link of document.querySelectorAll('[data-verify-business]')) {
        link.addEventListener('click', event => {
            if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
            event.preventDefault();
            if (pending) return;
            opener = link;
            load(link.href);
        });
    }
    dialog.addEventListener('click', event => {
        if (event.target.closest('[data-close-verification]')) dialog.close();
        const link = event.target.closest('nav a[href]');
        if (link) {
            event.preventDefault();
            load(link.href);
        }
    });
    // The shared confirmation dialog intercepts the initial submit in the capture phase.
    dialog.addEventListener('submit', event => {
        if (event.defaultPrevented) return;
        event.preventDefault();
        load(event.target.action, event.target);
    });
    dialog.addEventListener('close', () => {
        pending?.abort();
        pending = null;
        dialog.querySelector('.portal-toast')?.remove();
        panel.replaceChildren();
        opener?.focus({preventScroll: true});
    });
    if (dialog.hasAttribute('data-auto-open')) {
        opener = [...document.querySelectorAll('[data-verify-business]')].find(link => link.pathname === location.pathname);
        show();
        history.replaceState(history.state, '', dialog.dataset.index);
    }
}

setupVerification();
document.addEventListener('livewire:navigated', setupVerification);
