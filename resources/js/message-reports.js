// Delegate clicks so messages appended while the conversation is open work too.
document.addEventListener('click', event => {
    const button = event.target.closest?.('[data-report-message]');
    if (!button) return;

    const dialog = document.getElementById('message-report');
    const form = dialog.querySelector('form');
    const error = form.querySelector('[role=alert]');
    const submit = form.querySelector('[type=submit]');
    form.reset();
    form.action = button.dataset.reportMessage;
    error.hidden = true;
    dialog.querySelector('[data-excerpt]').textContent = button.closest('[data-message]').querySelector('div').textContent;
    dialog.oncancel = event => { if (submit.disabled) event.preventDefault(); };
    dialog.onclick = event => {
        if (!submit.disabled && event.target.closest('[data-cancel]')) dialog.close();
    };
    form.onsubmit = async event => {
        event.preventDefault();
        if (submit.disabled) return;
        submit.disabled = true;
        error.hidden = true;
        try {
            const response = await fetch(form.action, {
                method: 'POST', headers: {Accept: 'application/json'}, body: new URLSearchParams(new FormData(form)),
                signal: AbortSignal.timeout(15000),
            });
            const data = await response.json();
            if (!response.ok) {
                error.textContent = Object.values(data.errors ?? {}).flat()[0] ??
                    (response.status === 429 ? 'Please wait a minute before reporting again.' : 'This message is unavailable. Refresh and try again.');
                error.hidden = false;
                return;
            }
            dialog.close();
            const link = document.createElement('a');
            link.href = form.dataset.history;
            link.className = button.className;
            link.append(button.querySelector('svg'), 'Reported');
            button.replaceWith(link);
            link.focus({preventScroll: true});
            window.dispatchEvent(new CustomEvent('board-toast', {detail: {message: data.message}}));
        } catch {
            error.textContent = 'Could not confirm delivery. Check My reports before retrying.';
            error.hidden = false;
        } finally {
            submit.disabled = false;
        }
    };
    dialog.showModal();
});

// The queue never embeds private content. Each inspection is authorized and audited.
document.addEventListener('submit', async event => {
    const form = event.target;
    if (!form.matches('[data-inspect-report], [data-inspect-review]')) return;
    event.preventDefault();
    const button = form.querySelector('button');
    const dialog = document.getElementById(form.dataset.inspectReview || 'message-review');
    if (button.disabled || dialog.open) return;
    button.disabled = true;
    try {
        const response = await fetch(form.action, {
            method: 'POST', body: new FormData(form), redirect: 'error', signal: AbortSignal.timeout(15000),
        });
        if (!response.ok) throw new Error();
        const content = await response.text();
        if (dialog.open || !dialog.isConnected) return;
        dialog.innerHTML = content;
        dialog.onclose = () => dialog.replaceChildren();
        dialog.onclick = event => {
            if (event.target.closest('[data-cancel]')) dialog.close();
            const decision = event.target.closest('[data-decision]');
            if (decision) {
                decision.form.dataset.confirm = decision.dataset.decision;
                const finding = decision.form.elements.namedItem('violation_confirmed');
                if (finding?.checked) {
                    if (!['close', 'restore'].includes(decision.value)) {
                        event.preventDefault();
                        finding.focus();
                        finding.setCustomValidity('Clear this checkbox to continue the review without closing it.');
                        finding.reportValidity();
                        finding.setCustomValidity('');
                        return;
                    }
                    decision.form.dataset.confirm += ' This also records a confirmed policy violation.';
                    const note = decision.form.elements.namedItem('note');
                    if (!note.value.trim()) {
                        event.preventDefault();
                        note.setCustomValidity('Explain the confirmed violation in a private staff note.');
                        note.reportValidity();
                        note.setCustomValidity('');
                        return;
                    }
                }
                const identity = decision.form.querySelector('[data-identity-check]');
                if (identity) identity.required = decision.value === 'approved';
                const feedback = decision.form.elements.namedItem('feedback');
                if (feedback) feedback.required = decision.value !== 'approved';
                const message = decision.form.elements.namedItem('message');
                if (message && dialog.id === 'profile-review') message.required = ['request', 'hide'].includes(decision.value);
            }
        };
        dialog.showModal();
    } catch {
        const message = form.dataset.inspectReview === 'certificate-history'
            ? 'Could not open your review history. Refresh Certifications and try again.'
            : form.dataset.inspectReview
            ? 'This request is unavailable. Refresh the review queue and check the current status.'
            : 'Couldn’t open this report. Refresh and try again.';
        window.dispatchEvent(new CustomEvent('board-toast', {detail: {error: true, message}}));
    } finally {
        button.disabled = false;
    }
});
