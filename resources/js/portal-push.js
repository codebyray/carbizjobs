function notify(message) {
    window.dispatchEvent(new CustomEvent('board-toast', { detail: { message, error: true } }));
}

async function fingerprint(subscription) {
    if (!subscription) return '';
    const bytes = new TextEncoder().encode(subscription.endpoint);
    const hash = await crypto.subtle.digest('SHA-256', bytes);
    return Array.from(new Uint8Array(hash), n => n.toString(16).padStart(2, '0')).join('');
}

function publicKey(encoded) {
    const raw = atob(encoded.replace(/-/g, '+').replace(/_/g, '/'));
    return Uint8Array.from(raw, char => char.charCodeAt(0));
}

async function setupPush() {
    const root = document.getElementById('push-devices');
    if (!root || root.dataset.ready) return;
    root.dataset.ready = 'true';
    const status = root.querySelector('[data-push-status]');
    const connect = root.querySelector('[data-push-connect]');
    const { current, key, removed } = root.dataset;
    if (!key && !removed) return;
    if (!window.isSecureContext || !navigator.serviceWorker || !window.PushManager || !window.Notification) {
        const ios = /iPad|iPhone|iPod/.test(navigator.userAgent)
            || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
        status.textContent = ios && !navigator.standalone
            ? 'Add CarBizJobs to your Home Screen in Safari, then open the app there to enable alerts.'
            : 'Push is unavailable in this browser. Use a supported browser over HTTPS.';
        return;
    }

    try {
        const registration = await Promise.race([
            navigator.serviceWorker.ready,
            new Promise((_, reject) => setTimeout(reject, 8000)),
        ]);
        const manager = registration.pushManager;
        let subscription = await manager.getSubscription();
        const hash = await fingerprint(subscription);
        if (removed && removed === hash) {
            await subscription.unsubscribe();
            subscription = null;
        }
        if (!key) return;
        if (Notification.permission === 'denied') {
            status.textContent = 'Push is blocked. Allow notifications in your browser settings, then reload this page.';
            return;
        }

        const applicationServerKey = publicKey(key);
        const sameKey = sub => {
            const old = sub?.options?.applicationServerKey;
            return !old || String(new Uint8Array(old)) === String(applicationServerKey);
        };
        if (current && current === hash && Notification.permission === 'granted' && sameKey(subscription)) {
            status.textContent = 'Push is enabled on this browser. Manage it below.';
            return;
        }
        status.textContent = current ? 'Reconnect this browser to resume push alerts.' : 'Push is off on this browser.';
        if (!connect) return;
        const form = connect.querySelector('form');
        form.addEventListener('submit', async event => {
            event.preventDefault();
            const data = new FormData(form);
            const topics = data.getAll('topics[]');
            if (!topics.length) return notify('Select at least one topic.');
            const button = form.querySelector('button');
            if (button.disabled) return;
            button.disabled = true;
            try {
                // Keep the permission request directly inside the explicit user action.
                if (await Notification.requestPermission() !== 'granted') {
                    status.textContent = 'Push remains off. Check your browser permissions to enable alerts.';
                    notify('Notification permission was not granted.');
                    return;
                }
                subscription = await manager.getSubscription();
                if (subscription && !sameKey(subscription)) {
                    await subscription.unsubscribe();
                    subscription = null;
                }
                subscription ??= await manager.subscribe({ userVisibleOnly: true, applicationServerKey });
                const { endpoint, keys } = subscription.toJSON();
                const response = await fetch(form.action, {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json', 'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': data.get('_token'),
                    },
                    body: JSON.stringify({ name: data.get('name'), topics, subscription: { endpoint, keys } }),
                });
                if (response.status === 409) {
                    await subscription.unsubscribe();
                    return notify('This browser had another subscription. Enable again to connect a new one.');
                }
                if (response.status === 422) {
                    const result = await response.json();
                    return notify(Object.values(result.errors ?? {}).flat()[0] ?? result.message);
                }
                if (!response.ok || !(await response.json()).id) throw new Error();
                window.location.reload();
            } catch {
                notify('Could not enable push. Check your connection and browser settings, then try again.');
            } finally {
                button.disabled = false;
            }
        });
        connect.hidden = false;
    } catch {
        status.textContent = 'Could not check push support. Reload this page to try again.';
    }
}

setupPush();
document.addEventListener('livewire:navigated', setupPush);
