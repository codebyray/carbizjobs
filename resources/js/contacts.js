// A single composer serves the current page, including after portal navigation.
document.addEventListener('click', (event) => {
    const trigger = event.target.closest?.('[data-contact-url]');
    if (!trigger) return;

    const dialog = document.getElementById('contact-dialog');
    const form = dialog.querySelector('form');
    const company = form.elements.employer_id;
    const job = form.elements.job_listing_id;
    const error = form.querySelector('[role="alert"]');
    const send = form.querySelector('button[type="submit"]');

    form.reset();
    form.action = trigger.dataset.contactUrl;
    form.querySelector('[data-recipient]').textContent = trigger.dataset.contactName;
    error.hidden = true;
    company.onchange = () => {
        job.value = '';
        if (form.elements.recruiter_profile_id) form.elements.recruiter_profile_id.value = '';
        for (const option of form.querySelectorAll('option[data-company]')) {
            option.hidden = option.disabled = option.dataset.company !== company.value;
        }
    };
    if (trigger.dataset.employer) {
        company.value = trigger.dataset.employer;
        for (const option of company.options) option.disabled = option.value !== company.value;
    }
    company.onchange();
    if (trigger.dataset.job && [...job.options].some(option => !option.disabled && option.value === trigger.dataset.job)) {
        job.value = trigger.dataset.job;
    }
    dialog.oncancel = (event) => { if (send.disabled) event.preventDefault(); };
    for (const button of form.querySelectorAll('[data-dismiss]')) {
        button.onclick = () => { if (!send.disabled) dialog.close(); };
    }

    form.onsubmit = async (event) => {
        event.preventDefault();
        if (send.disabled) return;
        send.disabled = true;
        error.hidden = true;
        try {
            const body = new URLSearchParams(new FormData(form));
            if (trigger.dataset.origin) body.set('origin', trigger.dataset.origin);
            const response = await fetch(form.action, {
                method: 'POST', body, headers: {Accept: 'application/json'},
            });
            const result = await response.json();
            if (!response.ok || !result.url) {
                error.textContent = Object.values(result.errors ?? {}).flat()[0] ??
                    (response.status === 429 ? 'Please wait before sending another request.' : 'Contact is unavailable. Refresh the page and try again.');
                error.hidden = false;
                return;
            }
            dialog.close();
            form.reset();
            const link = document.createElement('a');
            link.className = 'contact-trigger';
            link.href = result.url;
            link.textContent = 'View request';
            trigger.replaceWith(link);
            link.focus({preventScroll: true});
            window.dispatchEvent(new CustomEvent('board-toast', {detail: {message: result.message}}));
        } catch {
            error.textContent = 'Could not confirm delivery. Check Sent requests before trying again.';
            error.hidden = false;
        } finally {
            send.disabled = false;
        }
    };
    dialog.showModal();
});
