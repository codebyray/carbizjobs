document.addEventListener('submit', async (event) => {
    const form = event.target;
    if (!form.matches('form[data-newsletter]')) return;
    event.preventDefault();
    if (form.hasAttribute('aria-busy')) return;

    const button = form.querySelector('button');
    form.setAttribute('aria-busy', 'true');
    button.disabled = true;
    let error = true;
    let message = 'Could not sign up for the newsletter. Please try again later.';
    try {
        const response = await fetch(form.action, {
            method: 'POST',
            headers: {Accept: 'application/json'},
            body: new URLSearchParams(new FormData(form)),
        });
        const result = await response.json().catch(() => ({}));
        if (response.ok && result.message) {
            form.reset();
            error = false;
            message = result.message;
        } else if (response.status === 429) {
            message = 'Too many signup attempts. Try again in a minute.';
        } else if (response.status === 419) {
            message = 'Refresh the page before signing up.';
        } else if (response.status === 422) {
            message = 'Enter a valid email address.';
            form.querySelector('input[type=email]').focus();
        } else if (response.status === 503 && result.message) {
            message = result.message;
        }
    } catch {
        message = 'Check your connection and try again.';
    } finally {
        form.removeAttribute('aria-busy');
        button.disabled = false;
    }
    window.dispatchEvent(new CustomEvent('board-toast', {detail: {message, error}}));
});
