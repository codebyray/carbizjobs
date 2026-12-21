function setupPipeline() {
    const root = document.querySelector('[data-pipeline]');
    if (!root || root.dataset.ready) return;
    root.dataset.ready = '1';

    const results = root.querySelector('[data-pipeline-results]');
    const add = root.querySelector('#pipeline-add');
    const detail = root.querySelector('#pipeline-detail');
    const filters = root.querySelector('.pipeline-filters');
    const board = () => results.querySelector('.pipeline-board');
    let dragging, busy = false;

    function toast(message, error = false) {
        document.querySelectorAll('.portal-toast').forEach(el => el.remove());
        window.dispatchEvent(new CustomEvent('board-toast', {detail: {message, error}}));
    }

    function updateArrows() {
        const rail = board();
        if (!results.querySelector('.pipeline-arrows')) return;
        results.querySelector('[data-shift="-1"]').disabled = rail.scrollLeft <= 1;
        results.querySelector('[data-shift="1"]').disabled = rail.scrollLeft + rail.clientWidth >= rail.scrollWidth - 1;
    }
    results.addEventListener('scroll', updateArrows, true);
    new ResizeObserver(updateArrows).observe(results);
    updateArrows();

    function filterJobs() {
        const {listing, company} = filters.elements;
        for (const option of listing.querySelectorAll('[data-company]')) {
            option.disabled = option.hidden = !!company.value && option.dataset.company !== company.value;
        }
        if (listing.selectedOptions[0]?.disabled) listing.value = '';
    }
    filterJobs();
    filters.elements.company.addEventListener('change', filterJobs);

    if (add?.hasAttribute('data-open-on-load')) {
        add.showModal();
        const url = new URL(location.href);
        url.searchParams.delete('candidate');
        history.replaceState(history.state, '', url);
    }
    if (root.dataset.added) {
        root.querySelector('[data-entry="' + root.dataset.added + '"]')?.scrollIntoView({block: 'nearest', inline: 'nearest'});
    }

    async function showDetails(url) {
        const response = await fetch(url, {redirect: 'error', signal: AbortSignal.timeout(15000)});
        if (!response.ok) throw new Error();
        const html = await response.text();
        if (!root.isConnected) return;
        detail.innerHTML = html;
        if (!detail.open) detail.showModal();
        detail.scrollTop = 0;
    }
    if (root.dataset.openEntry) {
        const url = new URL(location.href);
        url.searchParams.delete('entry');
        history.replaceState(history.state, '', url);
        showDetails(root.dataset.openEntry).catch(() => toast('This entry is unavailable. Refresh the pipeline and try again.', true));
    }
    detail.addEventListener('close', () => detail.replaceChildren());

    root.addEventListener('click', async event => {
        const control = event.target.closest('button');
        if (!control) return;
        if (control.hasAttribute('data-close')) control.closest('dialog').close();
        if (control.hasAttribute('data-open-add')) add.showModal();
        if (control.dataset.shift) {
            board().scrollBy({left: (board().firstElementChild.offsetWidth + 14) * Number(control.dataset.shift), behavior: 'smooth'});
        }
        if (control.dataset.details && !busy) {
            busy = true;
            try { await showDetails(control.dataset.details); }
            catch { toast('This entry is unavailable. Refresh the pipeline and try again.', true); }
            finally { busy = false; }
        }
    });

    function move(card, stage) {
        const form = card.querySelector('[data-move]');
        const select = form.querySelector('select');
        const from = select.querySelector('[selected]').value;
        select.value = from;
        if (stage === from || busy) return;
        form.elements.stage.value = stage;
        const submit = form.querySelector('button');
        delete form.dataset.confirm;
        if (['hired', 'rejected'].includes(stage)) {
            submit.textContent = 'Mark as ' + stage;
            form.dataset.confirm = card.querySelector('.pipeline-person strong').textContent + ' · ' +
                card.querySelector('.pipeline-job strong').textContent + (card.querySelector('.em-badge[data-details]') ? '. This clears the scheduled follow-up' : '') + '. The hiring team can see this change. No candidate message will be sent.';
        }
        form.requestSubmit(submit);
    }

    results.addEventListener('change', event => {
        if (event.target.matches('[data-stage-select]')) move(event.target.closest('[data-entry]'), event.target.value);
    });
    function clearDrop() {
        results.querySelectorAll('.is-target').forEach(el => el.classList.remove('is-target'));
    }
    function endDrag() {
        clearDrop();
        dragging?.classList.remove('is-dragging');
        dragging = null;
    }
    results.addEventListener('dragstart', event => {
        const card = event.target.closest('[draggable="true"]');
        if (!card || busy) return;
        dragging = card;
        event.dataTransfer.effectAllowed = 'move';
        event.dataTransfer.setData('text/plain', card.dataset.entry);
        card.classList.add('is-dragging');
    });
    results.addEventListener('dragover', event => {
        if (!dragging) return;
        event.preventDefault();
        const rail = board();
        const rect = rail.getBoundingClientRect();
        if (event.clientX < rect.left + 54) rail.scrollLeft -= 36;
        if (event.clientX > rect.right - 54) rail.scrollLeft += 36;
        clearDrop();
        const lane = event.target.closest('[data-stage]');
        if (lane && !lane.contains(dragging)) lane.classList.add('is-target');
    });
    results.addEventListener('dragend', endDrag);
    results.addEventListener('drop', event => {
        if (!dragging) return;
        event.preventDefault();
        const lane = event.target.closest('[data-stage]');
        if (lane) move(dragging, lane.dataset.stage);
        endDrag();
    });

    root.addEventListener('submit', async event => {
        const form = event.target;
        if (!form.matches('#pipeline-add form,[data-move],[data-note],[data-follow],[data-remove]')) return;
        event.preventDefault();
        if (busy) return;
        busy = true;
        const dialog = form.closest('dialog');
        const alert = dialog?.querySelector('[role=alert]');
        if (alert) alert.hidden = true;
        const button = event.submitter;
        if (button) button.disabled = true;
        const headers = {Accept: 'application/json'};
        let saved = false;
        try {
            const response = await fetch(form.getAttribute('action'), {
                method: 'POST', body: new FormData(form), headers, redirect: 'error', signal: AbortSignal.timeout(15000),
            });
            const data = await response.json();
            if (!response.ok) {
                const message = Object.values(data.errors ?? {}).flat()[0] ??
                    (response.status === 429 ? 'Please wait before making another change.' : 'This entry is unavailable. Refresh the pipeline.');
                if (alert) {
                    alert.textContent = message;
                    alert.hidden = false;
                } else toast(message, true);
                return;
            }
            saved = true;
            if (data.url) {
                location.assign(data.url);
                return;
            }
            if (form.matches('[data-note],[data-follow]') && detail.open) await showDetails(form.dataset.follow || form.action);
            else if (dialog) dialog.close();
            const refresh = await fetch(location.href, {headers, signal: AbortSignal.timeout(15000)});
            if (!refresh.ok) throw new Error();
            const page = await refresh.json();
            const left = board()?.scrollLeft ?? 0;
            const id = form.closest('[data-entry]')?.dataset.entry;
            results.innerHTML = page.html;
            if (board()) board().scrollLeft = left;
            if (id) {
                const select = results.querySelector('[data-entry="' + id + '"] select');
                select?.focus({preventScroll: true});
                select?.closest('[data-entry]').scrollIntoView({block: 'nearest', inline: 'nearest'});
            }
            updateArrows();
            if (refresh.redirected) history.replaceState(history.state, '', refresh.url);
            toast(data.message);
        } catch {
            toast(saved ? 'Saved. Refresh the pipeline to see your changes.' : 'Could not confirm the change. Refresh before retrying.', true);
        } finally {
            busy = false;
            if (button) button.disabled = false;
        }
    });
}

document.addEventListener('livewire:navigated', setupPipeline);
setupPipeline();
