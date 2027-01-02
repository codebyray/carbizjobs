import './job-comparison';
import './impressions';
import './job-report';
import './feedback';
import './newsletter';

document.addEventListener('alpine:init', () => {
    Alpine.data('employerFaqs', () => ({
        search: '', site: '', count: 0,
        init() {
            const entries = Array.from(this.$root.querySelectorAll('details[data-site]'), el => ({
                el, text: [el.querySelector('summary'), el.querySelector('p')]
                    .map(node => node.textContent.trim()).join(' ').toLowerCase(),
            }));
            const filter = () => {
                const query = this.search.trim().toLowerCase();
                let count = 0;
                for (const {el, text} of entries) {
                    const site = el.dataset.site;
                    el.hidden = !!(this.site && site !== 'company' && site !== this.site) || !text.includes(query);
                    el.open = !el.hidden && query !== '';
                    if (!el.hidden) count++;
                }
                this.count = count;
            };
            this.$watch('search', filter);
            this.$watch('site', filter);
        },
    }));

    Alpine.data('zipLookup', (endpoint, zip) => ({
        zip,
        place: '',
        init() { this.lookup(); },
        async lookup() {
            const code = this.zip;
            this.place = '';
            if (!/^\d{5}$/.test(code)) return;
            try {
                const response = await fetch(endpoint + '/' + code, {headers: {Accept: 'application/json'}});
                const location = await response.json();
                if (code !== this.zip) return;
                this.place = response.ok ? location.city + ', ' + location.state_code : 'ZIP code not found';
            } catch {
                if (code === this.zip) this.place = 'ZIP will be checked when you save';
            }
        },
    }));

    Alpine.data('filterGroup', (field, multiple, inline) => ({
        open: false,
        query: '',
        draft: [],
        current() {
            return this.$wire[field].split(',').filter(Boolean);
        },
        toggle() {
            this.draft = this.current();
            this.query = '';
            this.open = !this.open;
            if (this.open) {
                this.$nextTick(() => {
                    this.$refs.choices.scrollIntoView({block: 'nearest'});
                });
            }
        },
        checked(value) {
            return (inline ? this.current() : this.draft).includes(value);
        },
        choose(value) {
            const values = inline ? this.current() : this.draft;
            this.draft = !multiple ? [value]
                : values.includes(value) ? values.filter(v => v !== value) : [...values, value];
            if (inline) this.apply();
        },
        close() {
            this.open = false;
            this.$refs.trigger?.focus({preventScroll: true});
        },
        clearGroup() {
            this.draft = [];
            this.apply();
        },
        apply() {
            this.$wire.$set(field, this.draft.join(','));
            if (!inline) this.close();
        },
    }));

    Alpine.data('advancedFilters', () => ({
        openFilters() {
            this.setFields(false);
            this.$refs.advanced.showModal();
            this.$refs.advanced.querySelector('.advanced-body').scrollTop = 0;
        },
        setFields(clear) {
            for (const input of this.$refs.options.querySelectorAll('[name]')) {
                const field = input.name.replace('[]', '');
                const value = clear ? '' : this.$wire[field];
                if (input.type === 'checkbox') input.checked = value.split(',').includes(input.value);
                else input.value = value;
            }
        },
        applyFilters() {
            const data = new FormData(this.$refs.options);
            const names = new Set(Array.from(this.$refs.options.querySelectorAll('[name]'), input => input.name));
            // Stage the whole dialog so one request updates results, counts and pagination together.
            for (const name of names) {
                const field = name.replace('[]', '');
                const value = data.getAll(name).join(',');
                if (value !== this.$wire[field]) this.$wire.$set(field, value, false);
            }
            this.$refs.advanced.close();
            this.$wire.$commit();
        },
    }));

    Alpine.data('locationPicker', () => ({
        items: [],
        index: -1,
        request: 0,
        timer: null,
        dismiss() {
            clearTimeout(this.timer);
            this.request++;
            this.items = [];
            this.index = -1;
        },
        lookup(text) {
            this.dismiss();
            if (text.trim().length < 2) return;
            const request = this.request;
            this.timer = setTimeout(async () => {
                const items = await this.$wire.suggestLocations(text);
                if (request === this.request) this.items = items;
            }, 220);
        },
        step(direction) {
            if (!this.items.length) return;
            const size = this.items.length;
            this.index = this.index < 0 && direction < 0 ? size - 1 : (this.index + direction + size) % size;
        },
        select(item) {
            this.dismiss();
            this.$wire.$set('location', item.value, false);
            this.$refs.input.focus();
        },
    }));

    Alpine.data('featureRail', () => ({
        first: true,
        last: false,
        overflow: false,
        init() {
            this.$nextTick(() => this.measure());
        },
        measure() {
            const rail = this.$refs.rail;
            const max = rail.scrollWidth - rail.clientWidth;
            this.overflow = max > 2;
            this.first = rail.scrollLeft < 2;
            this.last = rail.scrollLeft >= max - 2;
        },
        slide(direction) {
            const rail = this.$refs.rail;
            const step = rail.children[1].offsetLeft - rail.children[0].offsetLeft;
            rail.scrollBy({left: step * direction, behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth'});
        },
    }));
});

function showBoardToast({message, error = false, copyUrl}) {
    const template = document.getElementById(error ? 'board-error-toast' : 'board-toast');
    if (!template) return;

    const toast = template.content.firstElementChild.cloneNode(true);
    toast.querySelector('[data-toast-text]').textContent = message;
    if (copyUrl) {
        const input = toast.querySelector('input');
        input.value = copyUrl;
        input.hidden = false;
    }

    // An open modal makes the rest of the document inert, including fixed elements.
    const dialog = document.querySelector('.pipeline-dialog[open]') ?? document.querySelector('.report-dialog[open]') ?? document.querySelector('.board-dialog[open]');
    document.querySelector('body > .portal-toast')?.remove();
    dialog?.querySelector('.portal-toast')?.remove();
    (dialog ?? document.body).append(toast);
}

window.addEventListener('board-toast', (event) => showBoardToast(event.detail));

document.addEventListener('submit', async (event) => {
    const form = event.target;
    if (!form.matches('[data-save-candidate]')) return;
    event.preventDefault();
    const button = form.querySelector('button');
    if (button.disabled) return;
    button.disabled = true;
    try {
        const response = await fetch(form.action, {
            method: 'POST', body: new FormData(form), headers: {Accept: 'application/json'},
        });
        if (!response.ok || response.redirected) {
            const message = response.status === 404
                ? 'This profile is no longer available.'
                : 'Unable to save this candidate. Refresh the page and try again.';
            showBoardToast({message, error: true});
            return;
        }
        const {message} = await response.json();
        const saved = form.nextElementSibling;
        saved.hidden = false;
        form.remove();
        saved.focus({preventScroll: true});
        showBoardToast({message});
    } catch {
        showBoardToast({message: 'Unable to save this candidate. Please try again.', error: true});
    } finally {
        button.disabled = false;
    }
});

document.addEventListener('submit', async (event) => {
    const form = event.target;
    if (!form.matches('#article-feedback, [data-faq-feedback]') || !event.submitter) return;

    event.preventDefault();
    if (form.hasAttribute('aria-busy')) return;

    const body = new URLSearchParams(new FormData(form, event.submitter));
    form.setAttribute('aria-busy', 'true');
    try {
        const response = await fetch(form.action, {
            method: 'POST', body, headers: {Accept: 'application/json'},
        });
        if (!response.ok) {
            const message = response.status === 429
                ? 'Please wait a minute before voting again.'
                : 'Unable to save feedback. Refresh the page and try again.';
            showBoardToast({message, error: true});
            return;
        }
        const {helpful, message} = await response.json();
        for (const button of form.querySelectorAll('button[name="helpful"]')) {
            button.setAttribute('aria-pressed', String((button.value === '1') === helpful));
        }
        showBoardToast({message});
    } catch {
        showBoardToast({message: 'Unable to save feedback. Please try again.', error: true});
    } finally {
        form.removeAttribute('aria-busy');
    }
});

document.addEventListener('click', async (event) => {
    const share = event.target.closest?.('[data-share-job]');
    if (share) {
        const url = share.dataset.shareJob;
        try {
            if (navigator.share) return await navigator.share({title: share.dataset.title, url});
            await navigator.clipboard.writeText(url);
            showBoardToast({message: 'Job link copied for sharing.'});
        } catch (error) {
            if (error.name !== 'AbortError') showBoardToast({message: 'Select and copy the link below.', copyUrl: url});
        }
        return;
    }
    const link = event.target.closest?.('[data-copy-profile], [data-copy-job]');
    if (!link || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;

    event.preventDefault();
    try {
        await navigator.clipboard.writeText(link.href);
        showBoardToast({message: link.hasAttribute('data-copy-job') ? 'Job link copied.' : link.hasAttribute('data-candidate') ? 'Profile link copied.' : 'Company link copied.'});
    } catch {
        showBoardToast({message: 'Select and copy the link below.', error: true, copyUrl: link.href});
    }
});
