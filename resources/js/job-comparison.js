document.addEventListener('alpine:init', () => {
    Alpine.data('comparisonColumns', () => ({
        previous: false,
        next: false,
        measure() {
            const view = this.$root;
            this.previous = view.scrollLeft > 1;
            this.next = view.scrollLeft + view.clientWidth < view.scrollWidth - 1;
        },
        move(direction) {
            const width = this.$root.querySelector('thead th:nth-child(2)').offsetWidth;
            this.$root.scrollBy({ left: direction * width });
        },
    }));

    Alpine.store('comparison', {
        items: [],
        busy: false,
        has(key) {
            return this.items.some(item => item.key === key);
        },
        async change(action, key) {
            if (this.busy) return;
            this.busy = true;
            try {
                const endpoint = document.querySelector('[data-compare-endpoint]')?.dataset.compareEndpoint;
                const origin = !endpoint && action === 'add' ? new URLSearchParams(location.search).get('location') : null;
                const response = await fetch(endpoint || '/jobs/compare', {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    },
                    body: JSON.stringify({action, key, origin}),
                });
                const result = await response.json();
                if (!Array.isArray(result.items)) throw new Error();
                this.items = result.items;
                window.dispatchEvent(new CustomEvent('board-toast', {detail: result}));
            } catch {
                window.dispatchEvent(new CustomEvent('board-toast', {detail: {
                    message: 'Couldn’t update your comparison. Refresh and try again.', error: true,
                }}));
            } finally {
                this.busy = false;
            }
        },
    });
});

// Returning from another page can restore an older tray from the browser's back/forward cache.
window.addEventListener('pageshow', event => {
    if (event.persisted && document.querySelector('[data-comparison-page]')) location.reload();
});
