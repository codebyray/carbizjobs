export function statusToast(message, error = false) {
    const template = document.getElementById(error ? 'portal-status-error' : 'portal-status-toast');
    if (!template) return;
    const toast = template.content.firstElementChild.cloneNode(true);
    toast.querySelector('[data-toast-text]').textContent = message;
    const container = document.querySelector('dialog[open]') ?? document.body;
    container.querySelector(':scope > .portal-toast')?.remove();
    container.append(toast);
}

// Keep a disconnected submission on the current page. Never save or replay it.
document.addEventListener('submit', event => {
    if (navigator.onLine || !document.querySelector('[data-live-portal]')) return;
    const form = event.target;
    if (form.method === 'dialog' || event.submitter?.getAttribute('formmethod') === 'dialog') return;
    event.preventDefault();
    event.stopImmediatePropagation();
    statusToast('Nothing was sent. Reconnect and try again.', true);
}, true);
