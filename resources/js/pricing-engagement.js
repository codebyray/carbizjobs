const pricing = document.querySelector('[data-pricing-endpoint]');
if (pricing) {
    const sent = new Set();
    function record(action) {
        if (sent.has(action)) return;
        sent.add(action);
        fetch(pricing.dataset.pricingEndpoint, {
            method: 'POST',
            keepalive: true,
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
            },
            body: JSON.stringify({action}),
        }).catch(() => sent.delete(action));
    }

    pricing.addEventListener('change', event => {
        if (event.target.matches('input[name="interval"][value="year"]:checked')) record('annual');
    });
    pricing.addEventListener('click', event => {
        const link = event.target.closest('[data-pricing-action]');
        if (link) record(link.dataset.pricingAction);
    });
    const comparison = pricing.querySelector('#compare');
    if (comparison && 'IntersectionObserver' in window) {
        const observer = new IntersectionObserver(entries => {
            if (entries.some(entry => entry.isIntersecting)) {
                record('compare');
                observer.disconnect();
            }
        });
        observer.observe(comparison);
    }
}
