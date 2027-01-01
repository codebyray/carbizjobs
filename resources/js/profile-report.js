document.addEventListener('alpine:init', () => {
    Alpine.data('profileReport', () => ({
        kind: 'profile', part: 'profile', subject: '', photos: [], reason: '', revision: '',
        error: '', sending: false, claim: false,

        openReport({kind, subject, photos, revision, endpoint}) {
            if (this.sending || this.$root.open) return;
            this.$refs.form.reset();
            this.$refs.form.action = endpoint;
            this.kind = this.part = kind;
            this.photos = photos ? photos.split(' ') : [];
            this.subject = subject;
            this.revision = revision;
            this.claim = false;
            this.error = this.reason = '';
            this.$nextTick(() => this.$root.showModal());
        },

        async send() {
            if (this.sending) return;
            const form = this.$refs.form;
            const body = new URLSearchParams(new FormData(form));
            this.sending = true;
            this.error = '';
            try {
                const response = await fetch(form.action, {
                    method: 'POST', body, redirect: 'error', headers: {Accept: 'application/json'},
                    signal: AbortSignal.timeout(15000),
                });
                if (response.status === 422) {
                    this.error = Object.values((await response.json()).errors).flat()[0];
                } else if (!response.ok) {
                    this.error = ({
                        403: 'You can’t report this item.',
                        404: 'This item is no longer available. Refresh the page.',
                        419: 'Your session expired. Refresh the page and try again.',
                        429: 'Please wait a minute before sending another report.',
                    })[response.status] ?? 'Could not send the report. Please try again.';
                } else {
                    const {message} = await response.json();
                    this.$root.close();
                    this.$dispatch('board-toast', {message});
                }
            } catch {
                this.error = 'Could not send the report. Please try again.';
            } finally {
                this.sending = false;
            }
        },
    }));
});
