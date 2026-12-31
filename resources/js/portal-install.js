import { watchUpdates } from './portal-updates';

const standalone = matchMedia('(display-mode: standalone)');
let invitation = null;
let installed = false;
let worker;
let message = '';

function updateInstallMenu() {
    const dialog = document.getElementById('portal-install');
    const trigger = document.querySelector('[data-install-open]');
    if (!dialog || !trigger) return;

    trigger.hidden = installed || standalone.matches || navigator.standalone === true;
    if (trigger.hidden && dialog.open) dialog.close();
    dialog.querySelector('[data-install-prompt]').hidden = !invitation;
    dialog.querySelector('[data-install-guide]').hidden = !!invitation;
    dialog.querySelector('[data-install-close]').textContent = invitation ? 'Not now' : 'Got it';
    const status = dialog.querySelector('[data-install-status]');
    status.hidden = !message;
    status.textContent = message;
}

function setupPortalApp() {
    const dialog = document.getElementById('portal-install');
    if (!dialog) return;

    if (!window.isSecureContext) {
        message = 'Open this page over HTTPS to install the app.';
    } else if ('serviceWorker' in navigator && !worker) {
        worker = navigator.serviceWorker.register(dialog.dataset.worker, { updateViaCache: 'none' })
            .then(registration => {
                message = '';
                watchUpdates(registration);
                updateInstallMenu();
            })
            .catch(() => {
                worker = null;
                message = 'Offline support is unavailable. Reload this page to try again.';
                updateInstallMenu();
            });
    }
    updateInstallMenu();
}

// Livewire replaces the settings layout without reloading the browser invitation.
setupPortalApp();
window.addEventListener('online', setupPortalApp);
document.addEventListener('livewire:navigated', setupPortalApp);
standalone.addEventListener('change', updateInstallMenu);
window.addEventListener('beforeinstallprompt', event => {
    if (!document.getElementById('portal-install') || standalone.matches || navigator.standalone) return;
    event.preventDefault();
    invitation = event;
    installed = false;
    updateInstallMenu();
});
window.addEventListener('appinstalled', () => {
    installed = true;
    invitation = null;
    updateInstallMenu();
    const toast = document.getElementById('portal-installed');
    if (toast) document.body.append(toast.content.cloneNode(true));
});

document.addEventListener('click', async event => {
    const dialog = document.getElementById('portal-install');
    if (!dialog) return;

    if (event.target.closest('[data-install-open]')) {
        const ios = /iPad|iPhone|iPod/.test(navigator.userAgent)
            || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
        const device = ios ? 'ios' : /Android/i.test(navigator.userAgent) ? 'android' : 'desktop';
        dialog.querySelector(`[data-device="${device}"]`).open = true;
        // Let the account menu finish closing before transferring focus.
        requestAnimationFrame(() => dialog.showModal());
        dialog.onclose = () => document.querySelector('[data-test="user-menu-button"]')?.focus();
        return;
    }

    const button = event.target.closest('[data-install-prompt]');
    if (!button || !invitation) return;

    const prompt = invitation;
    invitation = null; // Each browser invitation is single use.
    button.disabled = true;
    try {
        await prompt.prompt();
        const { outcome } = await prompt.userChoice;
        if (outcome === 'accepted') installed = true;
        dialog.close();
    } catch {
        message = 'The install prompt could not open. Use the steps below instead.';
    } finally {
        button.disabled = false;
        updateInstallMenu();
    }
});
