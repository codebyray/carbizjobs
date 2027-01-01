document.addEventListener('alpine:init', () => {
    Alpine.data('platformSettings', () => ({
        section: 'listings',
        changed: [],
        status: '',
        revealing: false,
        init() {
            const error = this.$root.querySelector('.settings-error');
            this.selectSection(error?.closest('[data-panel]').dataset.panel);
            this.track();
        },
        selectSection(key = location.hash.slice(1)) {
            const panels = Array.from(this.$root.querySelectorAll('[data-panel]'));
            this.section = panels.find(panel => panel.dataset.panel === key)?.dataset.panel ?? 'listings';
            const fragment = '#' + this.section;
            if (location.hash !== fragment) history.replaceState(history.state, '', fragment);
            this.$root.action = this.$root.action.split('#')[0] + fragment;
        },
        track() {
            const changes = [];
            for (const field of this.$root.querySelectorAll('[data-saved]')) {
                const toggle = field.type === 'checkbox';
                const value = toggle ? String(Number(field.checked)) : field.value;
                const saved = field.dataset.saved;
                if (field.type === 'number' && value !== '' ? Number(value) === Number(saved) : value === saved) {
                    delete field.dataset.settingChange;
                    continue;
                }
                changes.push(field.closest('[data-panel]').dataset.panel);
                const format = v => {
                    if (toggle) return v === '1' ? 'On' : 'Off';
                    if (field.tagName === 'SELECT') return Array.from(field.options).find(option => option.value === v)?.text ?? v;
                    return v || 'Blank';
                };
                field.dataset.settingChange = field.dataset.label + ' · ' + format(saved) + ' → ' + format(value);
            }
            this.changed = changes;
            this.status = changes.length ? changes.length + (changes.length === 1 ? ' unsaved change' : ' unsaved changes') : 'No unsaved changes';
        },
        showInvalid(event) {
            if (this.revealing) return event.preventDefault();
            const key = event.target.closest('[data-panel]').dataset.panel;
            if (this.section === key) return;
            event.preventDefault();
            this.revealing = true;
            this.selectSection(key);
            this.$nextTick(() => {
                this.revealing = false;
                event.target.reportValidity();
            });
        },
    }));
});
