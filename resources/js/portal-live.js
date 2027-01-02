import { statusToast } from './portal-status';

// A socket can only request a refresh. The authenticated portal supplies all HTML and counts.
let current;

function showThreads(count) {
    document.querySelectorAll('[data-thread-badge]').forEach(slot => {
        let badge = slot.querySelector('[data-unread-threads]');
        if (!count) return badge?.remove();
        if (!badge) {
            badge = document.createElement('span');
            badge.dataset.unreadThreads = '';
            badge.className = slot.closest('.portal-dock') ? 'dock-count'
                : 'ms-1 inline-block rounded-full bg-white px-2 text-xs text-blue-800';
            badge.innerHTML = '0<span class="sr-only"> unread conversations</span>';
            slot.append(badge);
        }
        badge.firstChild.textContent = count;
    });
}

function replaceContent(target, html) {
    if (!target || html === null || html === target.lastResponse) return;
    const focused = target.contains(document.activeElement) ? document.activeElement : null;
    const key = element => element.href || element.form?.action;
    const active = focused && key(focused);
    target.innerHTML = html;
    target.lastResponse = html;
    if (active) {
        const replacement = [...target.querySelectorAll('a, button')].find(item => key(item) === active);
        replacement?.focus({ preventScroll: true });
    }
}

function connect(root) {
    const { channel, state, key, auth, host, port, scheme } = root.dataset;
    const list = document.querySelector('[data-live-list]');
    const thread = document.querySelector('.pm-thread[data-url]');
    const notice = document.querySelector('[data-connection-notice]');
    const retry = notice.querySelector('[data-connection-retry]');
    let interrupted = !navigator.onLine;
    const url = new URL(state);
    if (list) {
        url.searchParams.set('screen', list.dataset.liveList);
        const query = new URLSearchParams(location.search);
        const filters = ['actions', 'candidate-actions'].includes(list.dataset.liveList) ? ['kind', 'page'] : ['folder', 'unread', 'page'];
        for (const name of filters) {
            if (query.has(name)) url.searchParams.set(name, query.get(name));
        }
    }

    const controller = new AbortController();
    const { signal } = controller;
    let echo, timer, schedule, pending = false, fetching = false, live = false;

    // Refresh traffic must not keep an unattended account signed in indefinitely.
    let lastActivity = Date.now();
    const idle = () => Date.now() - lastActivity >= 10 * 60 * 1000;
    function active() {
        const paused = idle();
        lastActivity = Date.now();
        if (paused) {
            status();
            sync();
        }
    }

    function status() {
        const offline = !navigator.onLine;
        const problem = offline || interrupted;
        notice.hidden = !problem;
        if (problem) {
            notice.querySelector('[data-connection-title]').textContent = offline ? 'You’re offline' : 'Updates interrupted';
            notice.querySelector('[data-connection-detail]').textContent = offline
                ? 'Stay on this page and reconnect before submitting.'
                : 'We’ll retry automatically. Your inbox may be out of date.';
            retry.disabled = fetching;
            retry.textContent = fetching ? 'Checking…' : 'Retry';
        }
        document.querySelectorAll('[data-live-status]').forEach(el => {
            el.hidden = false;
            el.dataset.connected = live && !problem && !idle() ? 'yes' : 'no';
            const label = offline ? 'Offline' : interrupted ? 'Reconnecting' : idle() ? 'Updates paused' : live ? 'Live' : 'Auto-refresh';
            if (el.textContent !== label) el.textContent = label;
        });
    }

    function stop() {
        controller.abort();
        clearTimeout(schedule);
        clearInterval(timer);
        echo?.disconnect();
    }

    async function refresh() {
        if (signal.aborted || document.hidden || !navigator.onLine) return;
        if (idle()) return status();
        if (fetching) {
            pending = true;
            return;
        }
        fetching = true;
        if (interrupted) status();
        const request = new AbortController();
        const cancel = () => request.abort();
        signal.addEventListener('abort', cancel, { once: true });
        const timeout = setTimeout(cancel, 10000);
        try {
            const response = await fetch(url, {
                signal: request.signal,
                // Laravel excludes AJAX requests from the session's previous page.
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, cache: 'no-store',
            });
            if (signal.aborted) return;
            if (response.redirected || [401, 403, 419].includes(response.status)) {
                stop();
                location.reload();
                return;
            }
            if (!response.ok) throw new Error();
            const data = await response.json();
            if (signal.aborted) return;
            window.dispatchEvent(new CustomEvent('announcement-count', { detail: data.announcementCount }));
            const bell = document.querySelector('[data-test="notification-bell"]');
            bell?.setAttribute('aria-label', 'Notifications, ' + data.unread + ' unread');
            const count = bell?.querySelector('[data-live-count]');
            if (count) {
                count.textContent = data.unread > 99 ? '99+' : data.unread;
                count.hidden = !data.unread;
            }
            const total = document.querySelector('[data-live-total]');
            if (total) total.textContent = data.unread + ' unread';
            replaceContent(document.querySelector('[data-live-recent]'), data.recent);
            replaceContent(list, data.list);
            showThreads(data.threads);
            if (interrupted && navigator.onLine) {
                interrupted = false;
                statusToast('Connected. Your inbox is up to date.');
            }
        } catch {
            if (!signal.aborted) interrupted = true;
        } finally {
            clearTimeout(timeout);
            signal.removeEventListener('abort', cancel);
            fetching = false;
            if (!signal.aborted) status();
            if (pending) {
                pending = false;
                requestRefresh();
            }
        }
    }

    function requestRefresh() {
        if (signal.aborted || document.hidden) return;
        clearTimeout(schedule);
        schedule = setTimeout(refresh, 120);
    }

    function sync() {
        if (signal.aborted || document.hidden || !navigator.onLine) return;
        if (idle()) return status();
        if (thread) window.dispatchEvent(new Event('portal-thread-sync'));
        requestRefresh();
    }

    function connection(ready) {
        if (signal.aborted) return;
        live = ready;
        status();
        clearInterval(timer);
        timer = setInterval(sync, live ? 60000 : (list || thread) ? 15000 : 45000);
        if (ready) sync();
    }

    for (const name of ['keydown', 'pointerdown', 'scroll']) {
        document.addEventListener(name, active, { signal, passive: true, capture: true });
    }
    window.addEventListener('portal-inbox-sync', requestRefresh, { signal });
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) {
            lastActivity = Date.now();
            status();
            sync();
        }
    }, { signal });
    retry.addEventListener('click', () => {
        if (!navigator.onLine) return statusToast('Still offline. Check your connection and try again.', true);
        sync();
    }, { signal });
    window.addEventListener('offline', () => {
        interrupted = true;
        status();
    }, { signal });
    window.addEventListener('online', () => { status(); sync(); }, { signal });
    connection(false);

    if (key) {
        import('./portal-socket').then(({ listen }) => {
            if (!signal.aborted) echo = listen({ channel, key, auth, host, port, scheme }, connection, sync);
        }).catch(() => connection(false));
    }
    return { root, stop };
}

function setup() {
    const root = document.querySelector('[data-live-portal]');
    if (root && current?.root === root) return;
    current?.stop();
    current = root ? connect(root) : null;
}

function disconnect() {
    current?.stop();
    current = null;
}

setup();
document.addEventListener('livewire:navigating', disconnect);
document.addEventListener('livewire:navigated', setup);
window.addEventListener('pagehide', disconnect);
window.addEventListener('pageshow', setup);
