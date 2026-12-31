document.addEventListener('alpine:init', () => {
    Alpine.data('alertPreview', endpoint => ({
        status: 'Checking current matches…',
        retry: false,
        timer: null,
        pending: null,
        init() { this.preview(); },
        destroy() {
            clearTimeout(this.timer);
            this.pending?.abort();
        },
        changed(event) {
            if (['name', 'frequency', 'delivery_time', 'timezone'].includes(event.target.name)) return;
            this.destroy();
            this.retry = false;
            this.status = 'Checking current matches…';
            this.timer = setTimeout(() => this.preview(), 450);
        },
        async preview() {
            const request = new AbortController();
            this.pending = request;
            this.retry = false;
            const body = new URLSearchParams(new FormData(this.$root));
            for (const key of ['_method', 'name', 'frequency', 'delivery_time', 'timezone']) body.delete(key);

            try {
                const response = await fetch(endpoint, {
                    method: 'POST', body, signal: request.signal, headers: { Accept: 'application/json' },
                });
                if (!response.ok) throw new Error();
                const { count } = await response.json();
                if (!request.signal.aborted) {
                    this.status = count === 1 ? '1 job matches now' : count.toLocaleString() + ' jobs match now';
                }
            } catch {
                if (request.signal.aborted) return;
                this.status = 'Preview unavailable. Check your filters or try again.';
                this.retry = true;
            }
        },
    }));
});
