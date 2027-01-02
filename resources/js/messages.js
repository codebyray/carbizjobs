document.addEventListener('alpine:init', () => {
    Alpine.data('privateThread', () => ({
        interval: null,
        fetching: false,
        reading: false,
        followReply: false,
        retry: false,
        stopped: false,
        sending: false,
        last: 0,
        focusHandler: null,
        init() {
            this.$nextTick(() => {
                this.last = Number(this.$refs.entries.lastElementChild?.dataset.message ?? 0);
                this.$refs.history.scrollTop = this.$refs.history.scrollHeight;
                this.focusHandler = () => this.sync();
                window.addEventListener('portal-thread-sync', this.focusHandler);
                if (!document.querySelector('[data-live-portal]')) {
                    document.addEventListener('visibilitychange', this.focusHandler);
                    this.interval = setInterval(this.focusHandler, 15000);
                }
                this.$refs.history.addEventListener('scroll', () => {
                    if (this.nearBottom()) {
                        this.$refs.jump.hidden = true;
                        this.read();
                    }
                });
                this.read();
            });
        },
        destroy() {
            this.stopped = true;
            clearInterval(this.interval);
            window.removeEventListener('portal-thread-sync', this.focusHandler);
            document.removeEventListener('visibilitychange', this.focusHandler);
        },
        jump() {
            this.$refs.history.scrollTop = this.$refs.history.scrollHeight;
            this.$refs.jump.hidden = true;
            this.read();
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
            const data = new URLSearchParams();
            data.set('_token', this.$root.querySelector('[name="_token"]').value);
            const through = this.last;
            data.set('through', through);
            try {
                const response = await fetch(this.$root.dataset.read, {method: 'POST', headers: {Accept: 'application/json'}, body: data});
                if (this.stopped || this.unavailable(response)) return;
                if (response.ok) {
                    unread.forEach(entry => entry.removeAttribute('data-unread'));
                    window.dispatchEvent(new Event('portal-inbox-sync'));
                }
            } catch {
                // The next refresh will retry unread acknowledgements.
            } finally {
                this.reading = false;
                if (this.last > through) this.read();
            }
        },
        unavailable(response) {
            if (!response.redirected && ![401, 403, 404, 419].includes(response.status)) return false;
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
                this.retry = true;
                this.followReply ||= sent;
                return;
            }
            this.fetching = true;
            try {
                const headers = {Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest'};
                const portal = document.querySelector('[data-live-portal]');
                if (portal) headers['X-Portal-Channel'] = portal.dataset.channel;
                const response = await fetch(this.$root.dataset.url + '?after=' + this.last, {headers, signal: AbortSignal.timeout(10000)});
                if (this.stopped || this.unavailable(response)) return;
                if (!response.ok) throw new Error();
                const result = await response.json();
                if (this.stopped) return;
                const follow = this.nearBottom() || sent;
                const identity = this.$root.querySelector('[data-recruiting-identity]');
                if (identity && typeof result.identity === 'string' && identity.lastMarkup !== result.identity) {
                    const expanded = identity.querySelector('details')?.open;
                    identity.innerHTML = result.identity;
                    identity.lastMarkup = result.identity;
                    if (expanded) identity.querySelector('details')?.setAttribute('open', '');
                }
                this.$root.querySelector('[data-archived]').hidden = !result.archived;
                const status = this.$root.querySelector('[data-question-status]');
                if (status && result.question_status) status.textContent = result.question_status;
                const archive = document.querySelector('[data-archive]');
                if (archive) {
                    archive.elements.action.value = result.archived ? 'restore' : 'archive';
                    archive.querySelector('button > span').textContent = result.archived ? 'Move to inbox' : 'Archive';
                }
                if (result.last > this.last) {
                    this.$root.querySelector('.pm-welcome')?.remove();
                    this.$refs.entries.insertAdjacentHTML('beforeend', result.html);
                    this.last = result.last;
                    if (follow) this.jump();
                    else this.$refs.jump.hidden = false;
                    if (result.more) this.retry = true;
                }
                this.$refs.status.hidden = true;
                await this.read();
            } catch {
                if (this.stopped) return;
                this.$refs.status.textContent = 'Couldn’t refresh the conversation. Retrying shortly.';
                this.$refs.status.hidden = false;
            } finally {
                this.fetching = false;
                if (this.retry) {
                    const follow = this.followReply;
                    this.retry = this.followReply = false;
                    this.sync(follow);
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
                const response = await fetch(form.action, {method: 'POST', body: new URLSearchParams(new FormData(form)), headers: {Accept: 'application/json'}});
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
