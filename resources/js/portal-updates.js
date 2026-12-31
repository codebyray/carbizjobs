import { statusToast } from './portal-status';

export function watchUpdates(registration) {
    let controller = navigator.serviceWorker.controller;
    let newerController = false;
    let applying = false;
    let checking = false;
    let lastCheck = Date.now();
    let timeout;
    const snooze = 'cbj.update-later';
    let deferredUntil = 0;
    try { deferredUntil = Number(sessionStorage.getItem(snooze)); } catch {}

    function render() {
        const notice = document.querySelector('[data-update-notice]');
        if (!notice) return;
        const check = document.querySelector('[data-check-update]');
        check.hidden = false;
        check.disabled = checking || applying;
        notice.hidden = Date.now() < deferredUntil || !(registration.waiting || newerController);
        notice.querySelector('[data-update-later]').disabled = applying;
        const apply = notice.querySelector('[data-update-apply]');
        apply.disabled = applying;
        apply.textContent = applying ? 'Updating…' : 'Reload now';
    }

    function snoozePrompt(later) {
        deferredUntil = later ? Date.now() + 60 * 60 * 1000 : 0;
        try {
            if (later) sessionStorage.setItem(snooze, deferredUntil);
            else sessionStorage.removeItem(snooze);
        } catch { /* Storage may be disabled. */ }
        render();
    }

    function observe() {
        const worker = registration.installing;
        if (!worker) return;
        worker.addEventListener('statechange', render);
    }

    function failed() {
        applying = false;
        render();
        statusToast('The update could not finish. Please try again.', true);
    }

    function apply() {
        if (applying || !navigator.onLine) return;
        snoozePrompt(false);
        if (!registration.waiting) {
            if (newerController) location.reload();
            return;
        }
        applying = true;
        render();
        timeout = setTimeout(failed, 12000);
        registration.waiting.postMessage('activate-update');
    }

    async function check(manual = false) {
        if (checking || applying || !document.getElementById('portal-install')) return;
        if (!navigator.onLine) {
            if (manual) statusToast('Reconnect to check for updates.', true);
            return;
        }
        if (!manual && (document.hidden || Date.now() - lastCheck < 30 * 60 * 1000)) return;
        if (manual) snoozePrompt(false);
        if (registration.waiting || newerController) return render();
        checking = true;
        lastCheck = Date.now();
        render();
        try {
            await registration.update();
            if (manual && !registration.waiting && !registration.installing && !newerController) {
                statusToast('Your app is up to date.');
            }
        } catch {
            if (manual) statusToast('Couldn’t check for updates. Try again shortly.', true);
        } finally {
            checking = false;
            render();
        }
    }

    // A first installation and another tab's activation must never reload a draft.
    navigator.serviceWorker.addEventListener('controllerchange', () => {
        const next = navigator.serviceWorker.controller;
        if (controller && next && controller !== next) newerController = true;
        controller = next;
        if (applying && next) {
            clearTimeout(timeout);
            applying = false;
            if (navigator.onLine && document.getElementById('portal-install')) return location.reload();
        }
        render();
    });
    registration.addEventListener('updatefound', observe);
    observe();
    render();

    document.addEventListener('click', event => {
        if (event.target.closest('[data-update-later]')) snoozePrompt(true);
        if (event.target.closest('[data-update-apply]')) apply();
        if (event.target.closest('[data-check-update]')) check(true);
    });
    document.addEventListener('livewire:navigated', render);
    window.addEventListener('pageshow', render);
    document.addEventListener('visibilitychange', () => check());
    setInterval(() => check(), 30 * 60 * 1000);
}
