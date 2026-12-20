document.addEventListener('alpine:init', () => {
    Alpine.data('privateThread', () => ({
        interval: null,
        fetching: false,
        reading: false,
        counted: false,
        retry: false,
        stopped: false,
        sending: false,
        last: 0,
        focusHandler: null,
        init() {
            this.$nextTick(() => {
                this.counted = !this.$refs.entries.querySelector('[data-unread]') || !!this.$root.querySelector('[data-archived]');
                this.last = Number(this.$refs.entries.lastElementChild?.dataset.message ?? 0);
                this.$refs.history.scrollTop = this.$refs.history.scrollHeight;
                this.focusHandler = () => this.sync();
                document.addEventListener('visibilitychange', this.focusHandler);
                this.interval = setInterval(this.focusHandler, 15000);
                this.$refs.history.addEventListener('scrollend', () => this.read());
                this.read();
            });
        },
        destroy() {
            clearInterval(this.interval);
            document.removeEventListener('visibilitychange', this.focusHandler);
        },
        nearBottom() {
            const area = this.$refs.history;
            return area.scrollHeight - area.scrollTop - area.clientHeight < 48;
        },
        async read() {
            if (this.stopped || document.hidden || !this.nearBottom()) return;
            const unread = this.$refs.entries.querySelectorAll('[data-unread]');
            if (!unread.length || this.reading) return;
            this.reading = true;
            const data = new FormData();
            data.set('_token', this.$root.querySelector('[name="_token"]').value);
            data.set('through', this.last);
            try {
                const response = await fetch(this.$root.dataset.read, {method: 'POST', headers: {Accept: 'application/json'}, body: data});
                if (this.stopped || this.unavailable(response)) return;
                if (response.ok) {
                    unread.forEach(entry => entry.removeAttribute('data-unread'));
                    const badge = document.querySelector('[data-unread-threads]');
                    if (badge && !this.counted) {
                        this.counted = true;
                        const count = Number(badge.firstChild.textContent) - 1;
                        if (count > 0) badge.firstChild.textContent = count;
                        else badge.remove();
                    }
                }
            } catch {
                // The next refresh will retry unread acknowledgements.
            } finally {
                this.reading = false;
            }
        },
        unavailable(response) {
            if (![401, 403, 404, 419].includes(response.status)) return false;
            this.stopped = true;
            this.destroy();
            const notice = document.createElement('p');
            notice.className = 'em-card em-empty';
            notice.setAttribute('role', 'alert');
            notice.textContent = 'This conversation is no longer available. Return to Messages to check your inbox.';
            this.$root.closest('.pm-grid')?.replaceWith(notice);
            return true;
        },
        async sync(sent = false) {
            if (this.stopped || document.hidden) return;
            if (this.fetching) {
                if (sent) this.retry = true;
                return;
            }
            this.fetching = true;
            try {
                const response = await fetch(this.$root.dataset.url + '?after=' + this.last, {headers: {Accept: 'application/json'}});
                if (this.stopped || this.unavailable(response)) return;
                if (!response.ok) throw new Error();
                const result = await response.json();
                const follow = this.nearBottom() || sent;
                if (result.last > this.last) {
                    if (this.$root.querySelector('[data-archived]')) {
                        this.$root.querySelector('[data-archived]').remove();
                        const archive = document.querySelector('[data-archive]');
                        if (archive) {
                            archive.elements.action.value = 'archive';
                            archive.querySelector('button > span').textContent = 'Archive';
                        }
                    }
                    this.$root.querySelector('.pm-welcome')?.remove();
                    this.$refs.entries.insertAdjacentHTML('beforeend', result.html);
                    this.last = result.last;
                    if (follow) this.$refs.history.scrollTop = this.$refs.history.scrollHeight;
                }
                this.$refs.status.hidden = true;
                await this.read();
            } catch {
                this.$refs.status.textContent = 'Couldn’t refresh the conversation. Retrying shortly.';
                this.$refs.status.hidden = false;
            } finally {
                this.fetching = false;
                if (this.retry) {
                    this.retry = false;
                    this.sync(true);
                }
            }
        },
        toast(message, error = false) {
            document.querySelector('body > .portal-toast')?.remove();
            window.dispatchEvent(new CustomEvent('board-toast', {detail: {message, error}}));
        },
        async send() {
            const form = this.$refs.compose;
            if (this.sending || this.stopped) return;
            if (!form.elements.body.value.trim()) return this.toast('Enter a message before sending.', true);
            this.sending = true;
            const button = form.querySelector('button');
            button.disabled = form.elements.body.readOnly = true;
            try {
                const response = await fetch(form.action, {method: 'POST', body: new FormData(form), headers: {Accept: 'application/json'}});
                if (this.stopped || this.unavailable(response)) return;
                const result = await response.json();
                if (!response.ok) {
                    this.toast(Object.values(result.errors ?? {}).flat()[0] ??
                        (response.status === 429 ? 'Please wait a minute before sending again.' : 'Message could not be sent.'), true);
                    return;
                }
                form.elements.body.value = '';
                form.elements.client_id.value = result.next;
                this.toast(result.message);
                await this.sync(true);
            } catch {
                this.toast('Couldn’t confirm delivery. You can retry the same message safely.', true);
            } finally {
                this.sending = false;
                button.disabled = form.elements.body.readOnly = false;
                form.elements.body.focus({preventScroll: true});
            }
        },
    }));
});
