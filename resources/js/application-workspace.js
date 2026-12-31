import { statusToast } from './portal-status';

function setupWorkspace() {
    const root = document.querySelector('[data-workspace]');
    if (!root || root.dataset.ready) return;
    root.dataset.ready = 'true';
    const results = root.querySelector('[data-results]');
    const dialog = root.querySelector('dialog');
    const board = () => results.querySelector('.pipeline-board');
    let busy = false, dragging = null;

    function updateFields() {
        const stage = dialog.querySelector('[name="status"]').value;
        const closed = ['rejected', 'archived'].includes(stage);
        for (const [selector, hide] of [['[data-applied]', stage === 'saved'], ['[data-follow]', closed], ['[data-closed]', !closed]]) {
            const row = dialog.querySelector(selector);
            if (!row) continue;
            row.hidden = hide;
            if (row.querySelector('input')) row.querySelector('input').disabled = hide;
        }
    }

    function arrows() {
        const rail = board();
        const controls = root.querySelector('.pipeline-arrows');
        controls.hidden = !rail || rail.scrollWidth <= rail.clientWidth + 1;
        if (!rail) return;
        controls.firstElementChild.disabled = rail.scrollLeft < 1;
        controls.lastElementChild.disabled = rail.scrollLeft + rail.clientWidth >= rail.scrollWidth - 1;
    }

    results.addEventListener('scroll', arrows, true);
    new ResizeObserver(arrows).observe(results);
    arrows();
    root.addEventListener('click', async event => {
        const button = event.target.closest('button');
        if (!button || busy) return;
        if (button.hasAttribute('data-close')) return dialog.close();
        if (button.dataset.laneShift) {
            const rail = board();
            rail.scrollBy({ left: Number(button.dataset.laneShift) * (rail.firstElementChild.offsetWidth + 14), behavior: 'smooth' });
        }
        if (!button.dataset.editor) return;
        busy = true;
        try {
            const response = await fetch(button.dataset.editor, {
                redirect: 'error', cache: 'no-store', signal: AbortSignal.timeout(15000),
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
            });
            if (!response.ok || !root.isConnected) throw new Error();
            dialog.innerHTML = await response.text();
            updateFields();
            dialog.showModal();
            dialog.scrollTop = 0;
        } catch {
            statusToast('Could not open this card. Refresh the workspace and try again.', true);
        } finally {
            busy = false;
        }
    });
    dialog.addEventListener('change', updateFields);
    dialog.addEventListener('close', () => dialog.replaceChildren());
    dialog.addEventListener('cancel', event => { if (busy) event.preventDefault(); });

    async function save(path, body) {
        if (busy) return;
        busy = true;
        root.setAttribute('aria-busy', 'true');
        const url = new URL(path);
        url.search = location.search;
        const scroll = board()?.scrollLeft ?? 0;
        try {
            const response = await fetch(url, {
                method: 'POST', body: new URLSearchParams(body), redirect: 'error', signal: AbortSignal.timeout(20000),
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            const data = await response.json();
            if (!root.isConnected) return;
            if (!response.ok) {
                if ([409, 422].includes(response.status)) return statusToast(data.message, true);
                throw new Error();
            }
            if (dialog.open) dialog.close();
            results.innerHTML = data.html;
            if (board()) board().scrollLeft = scroll;
            arrows();
            const target = results.querySelector('[data-key="' + data.key + '"] [data-editor]');
            target?.focus({ preventScroll: true });
            target?.scrollIntoView({ block: 'nearest', inline: 'nearest' });
            statusToast(target ? data.message : data.message + ' This card is outside the current view.');
        } catch {
            statusToast('Could not confirm the change. Refresh the workspace before trying again.', true);
        } finally {
            busy = false;
            root.removeAttribute('aria-busy');
        }
    }

    dialog.addEventListener('submit', event => {
        event.preventDefault();
        const form = event.target;
        save(form.action, new FormData(form));
    });

    function clearDrag() {
        dragging?.classList.remove('is-dragging');
        results.querySelector('.is-target')?.classList.remove('is-target');
        dragging = null;
    }

    results.addEventListener('dragstart', event => {
        if (busy || !event.target.matches('[data-key][draggable]')) return event.preventDefault();
        dragging = event.target;
        event.dataTransfer.setData('text/plain', dragging.dataset.key);
        event.dataTransfer.effectAllowed = 'move';
        dragging.classList.add('is-dragging');
    });
    results.addEventListener('dragend', clearDrag);
    results.addEventListener('dragover', event => {
        if (!dragging) return;
        const rail = board();
        const bounds = rail.getBoundingClientRect();
        if (event.clientX < bounds.left + 40) rail.scrollLeft -= 25;
        if (event.clientX > bounds.right - 40) rail.scrollLeft += 25;
        const lane = event.target.closest('[data-stage]');
        results.querySelector('.is-target')?.classList.remove('is-target');
        if (!lane || lane.contains(dragging)) return;
        event.preventDefault();
        lane.classList.add('is-target');
    });
    results.addEventListener('drop', event => {
        const lane = event.target.closest('[data-stage]');
        if (!dragging || !lane || lane.contains(dragging)) return;
        event.preventDefault();
        const data = new FormData();
        data.set('_token', root.dataset.token);
        data.set('_method', 'PATCH');
        data.set('revision', dragging.dataset.revision);
        data.set('status', lane.dataset.stage);
        save(dragging.dataset.url, data);
        clearDrag();
    });
}

setupWorkspace();
document.addEventListener('livewire:navigated', setupWorkspace);
