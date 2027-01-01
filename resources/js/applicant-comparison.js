function setupComparison() {
    const form = document.querySelector('#applicant-comparison');
    if (!form || form.dataset.ready) return;
    form.dataset.ready = '1';
    const tray = form.querySelector('[aria-live]');
    function sync() {
        const keys = new Set([...tray.querySelectorAll('[name="remove"]')].map(button => button.value));
        document.querySelectorAll('[data-compare-person]').forEach(button => {
            const selected = keys.has(button.value);
            button.name = selected ? 'remove' : 'add';
            button.setAttribute('aria-pressed', String(selected));
            button.classList.toggle('primary', selected);
            button.querySelector('span').textContent = selected ? 'Selected' : 'Compare';
        });
    }
    sync();
    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (!event.submitter || form.hasAttribute('aria-busy')) return;
        const button = event.submitter;
        const body = new URLSearchParams(new FormData(form));
        body.set(button.name, button.value);
        form.setAttribute('aria-busy', 'true');
        try {
            const result = await fetch(form.action, {
                method: 'POST', body, headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
            });
            if (!result.ok) {
                const message = result.status === 422 ? (await result.json()).message || 'Choose an applicant to compare.'
                    : 'Could not update the comparison. Refresh to check which records are available.';
                window.dispatchEvent(new CustomEvent('board-toast', {detail: {message, error: true}}));
                return;
            }
            tray.innerHTML = (await result.json()).html;
            sync();
            if (!button.isConnected) {
                const original = [...document.querySelectorAll('[data-compare-person]')].find(el => el.value === button.value);
                (tray.querySelector('button') || original || document.querySelector('[data-compare-person]'))?.focus({preventScroll: true});
            }
        } catch {
            window.dispatchEvent(new CustomEvent('board-toast', {detail: {message: 'Refresh to check your comparison.', error: true}}));
        } finally {
            form.removeAttribute('aria-busy');
        }
    });
    const results = document.querySelector('[data-pipeline-results]');
    if (results) new MutationObserver(sync).observe(results, {childList: true});
}

document.addEventListener('livewire:navigated', setupComparison);
setupComparison();
