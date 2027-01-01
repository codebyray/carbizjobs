document.addEventListener('alpine:init', () => {
    Alpine.data('screeningEditor', (initial, sets, limit, types) => ({
        selected: '',
        types,
        limit,
        rows: [],
        nextKey: 0,
        init() {
            if (Array.isArray(initial)) initial.slice(0, limit).forEach(item => this.add(item, false));
        },
        get preview() { return sets[this.selected]?.questions ?? []; },
        get full() { return this.rows.length >= limit; },
        get canAddSet() {
            return this.preview.length + this.rows.length <= limit && !this.preview.some(item => this.contains(item));
        },
        field(index, key) { return 'application_questions[' + index + '][' + key + ']'; },
        contains(item) {
            return this.rows.some(row => row.prompt.trim().toLowerCase() === item.prompt.trim().toLowerCase());
        },
        addSet() {
            if (!this.canAddSet) return;
            this.preview.forEach(item => this.add(item, false));
            this.selected = '';
        },
        add(item = {}, focus = true) {
            if (this.full) return;
            const key = this.nextKey++;
            this.rows.push({
                key,
                prompt: typeof item?.prompt === 'string' ? item.prompt : '',
                type: Object.hasOwn(this.types, item?.type) ? item.type : 'text',
                required: [false, 0, '0'].includes(item?.required) ? '0' : '1',
                choices: Array.isArray(item?.choices) ? item.choices.join('\n') : '',
            });
            if (focus) this.$nextTick(() => this.$root.querySelectorAll('input')[this.rows.length - 1]?.focus());
        },
        moveUp(index) {
            if (index > 0) this.rows.splice(index - 1, 0, this.rows.splice(index, 1)[0]);
        },
    }));
});
