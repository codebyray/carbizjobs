// Observe cards instead of counting HTML renders, including changes made by Livewire.
if ('IntersectionObserver' in window && document.querySelector('meta[name="csrf-token"]')) {
    const visible = new Map();
    const pending = new Map();
    const selector = '[data-impression]';
    let flushTimer;

    function flush() {
        for (const [key, jobs] of pending) {
            const [source, kind] = key.split(':');
            const ids = Array.from(jobs);
            while (ids.length) {
                fetch('/listing-impressions', {
                    method: 'POST',
                    keepalive: true,
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    },
                    body: JSON.stringify({source, kind, ids: ids.splice(0, 30)}),
                }).catch(() => {}); // Analytics must never interrupt job browsing.
            }
        }
        pending.clear();
        flushTimer = null;
    }

    function stop(card) {
        clearTimeout(visible.get(card));
        visible.delete(card);
    }

    function start(card) {
        if (document.hidden || visible.has(card)) return;
        const key = card.dataset.impression;
        visible.set(card, setTimeout(() => {
            stop(card);
            if (!card.isConnected || document.hidden || key !== card.dataset.impression) return;
            observer.unobserve(card);
            const [source, id, kind = 'direct'] = key.split(':');
            const batch = source + ':' + kind;
            if (!pending.has(batch)) pending.set(batch, new Set());
            pending.get(batch).add(Number(id));
            flushTimer ??= setTimeout(flush, 150);
        }, 1000));
    }

    const observer = new IntersectionObserver(entries => {
        for (const entry of entries) {
            if (entry.intersectionRatio >= 0.5) start(entry.target);
            else stop(entry.target);
        }
    }, {threshold: 0.5});

    function observe(root) {
        if (root.matches?.(selector)) observer.observe(root);
        root.querySelectorAll?.(selector).forEach(card => observer.observe(card));
    }

    observe(document);
    new MutationObserver(records => {
        for (const record of records) {
            if (record.type === 'attributes') {
                stop(record.target);
                observer.unobserve(record.target);
                observe(record.target);
            }
            record.addedNodes.forEach(observe);
        }
    }).observe(document.body, {childList: true, subtree: true, attributes: true, attributeFilter: ['data-impression']});

    document.addEventListener('visibilitychange', () => {
        if (document.hidden) {
            visible.forEach((timer, card) => stop(card));
            observer.disconnect();
            clearTimeout(flushTimer);
            flush();
        } else observe(document);
    });
}
