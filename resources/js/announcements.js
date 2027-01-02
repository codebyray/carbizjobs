function updateCount(count) {
    if (!Number.isInteger(count)) return;
    const trigger = document.querySelector('[data-test="announcement-button"]');
    trigger?.setAttribute('aria-label', 'Announcements, ' + count + ' unread');
    document.querySelectorAll('[data-announcement-badge]').forEach(badge => {
        badge.hidden = !count;
        const number = badge.querySelector('[data-announcement-number]');
        if (number) number.textContent = count;
        else badge.textContent = count > 99 ? '99+' : count;
    });
}

window.addEventListener('announcement-count', event => updateCount(event.detail));

function setup() {
    const panel = document.getElementById('announcement-panel');
    const trigger = document.querySelector('[data-test="announcement-button"]');
    if (!panel || !trigger || panel.dataset.ready) return;
    panel.dataset.ready = 'true';

    const content = panel.querySelector('[data-panel-content]');
    const progress = panel.querySelector('[role="status"]');
    const close = panel.querySelector('.announcement-close');
    const preview = document.querySelector('[data-announcement-preview]');
    let pending;
    let previousItem;

    async function load(options = {}, mark) {
        if (pending) return;
        const controller = new AbortController();
        pending = controller;
        const timeout = setTimeout(() => controller.abort(), 12000);
        content.setAttribute('aria-busy', 'true');
        progress.textContent = mark ? 'Saving…' : 'Loading announcements…';
        const url = new URL(mark || panel.dataset.url);
        if (preview) options.dashboard = 1;
        url.search = new URLSearchParams(options);
        try {
            const response = await fetch(url, {
                method: mark ? 'PATCH' : 'GET',
                signal: controller.signal,
                cache: 'no-store',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                },
            });
            if (response.redirected || !response.ok) throw new Error();
            const result = await response.json();
            if (pending !== controller) return;
            if (mark) {
                window.dispatchEvent(new Event('portal-inbox-sync'));
            }
            updateCount(result.count);
            if (preview) preview.innerHTML = result.preview;
            content.innerHTML = result.html;
            progress.textContent = '';
            const returned = previousItem && content.querySelector('[data-open="' + previousItem + '"]');
            const target = content.querySelector('[data-back]') || returned || content.querySelector('[aria-pressed="true"]');
            target?.focus({ preventScroll: true });
            if (returned) returned.scrollIntoView({ block: 'nearest' });
            if (returned || !options.selected) previousItem = null;
        } catch {
            if (pending !== controller) return;
            content.replaceChildren();
            progress.textContent = 'Could not refresh announcements. ';
            const retry = document.createElement('button');
            retry.type = 'button';
            retry.textContent = 'Reload';
            retry.onclick = () => load();
            progress.append(retry);
            retry.focus({ preventScroll: true });
        } finally {
            clearTimeout(timeout);
            if (pending === controller) {
                pending = null;
                content.removeAttribute('aria-busy');
            }
        }
    }

    trigger.addEventListener('click', () => {
        previousItem = null;
        panel.showModal();
        load();
    });
    close.addEventListener('click', () => panel.close());
    panel.addEventListener('click', event => {
        if (event.target === panel && event.clientX < panel.getBoundingClientRect().left) panel.close();
    });
    panel.addEventListener('close', () => {
        pending?.abort();
        pending = null;
        content.replaceChildren();
        progress.textContent = '';
        trigger.focus({ preventScroll: true });
    });

    content.addEventListener('click', event => {
        const button = event.target.closest('button');
        if (!button || pending) return;
        const { page, unread } = content.firstElementChild.dataset;
        const { filter, go, open, mark, selected, revision, read } = button.dataset;
        if (filter !== undefined) return load({ unread: filter });
        if (go) return load({ unread, page: go });
        if (open) {
            previousItem = open;
            return load({ unread, page, selected: open });
        }
        if (mark) return load({ unread, page, ...(selected && { selected }), ...(revision && { revision, read }) }, mark);
        if (button.hasAttribute('data-back')) load({ unread, page });
    });
}

setup();
document.addEventListener('livewire:navigated', setup);
