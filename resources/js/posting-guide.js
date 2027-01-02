// Keep every field in the original form so switching modes preserves file inputs,
// the live quality checks and the server's single save/validation boundary.
document.addEventListener('alpine:init', () => {
    Alpine.data('listingSelection', (choices, labels, help) => ({
        operation: '',
        picked: [],
        get eligible() {
            return Object.keys(choices).filter(id => choices[id].includes(this.operation));
        },
        get summary() {
            return help[this.operation] || 'Choose an action to see which listings are eligible on this page.';
        },
        get label() {
            return this.operation ? labels[this.operation] + ' (' + this.picked.length + ')' : 'Review selection';
        },
    }));

    Alpine.data('additionalLocations', (initial, capacity, expanding) => ({
        capacity,
        minimum: expanding ? 1 : 0,
        nextId: initial.length,
        rows: initial.map((code, id) => ({ id, initial: code })),
        init() {
            if (this.minimum && !this.rows.length) this.add();
        },
        add() {
            if (this.rows.length >= this.capacity) return;
            this.rows.push({id: this.nextId++, initial: ''});
            this.focusRow(this.rows.length - 1);
        },
        remove(index) {
            if (this.rows.length <= this.minimum) return;
            this.rows.splice(index, 1);
            this.focusRow(index);
        },
        focusRow(index) {
            this.$nextTick(() => {
                const group = this.$refs.locationRows;
                if (group.offsetParent) (group.querySelectorAll('input')[index] || this.$refs.add).focus();
                group.dispatchEvent(new Event('change', { bubbles: true }));
            });
        },
    }));

    Alpine.data('postingGuide', (hasErrors, labels) => ({
        labels,
        all: hasErrors,
        index: 0,
        get last() { return this.index === this.labels.length - 1; },
        get panels() { return this.$root.querySelectorAll('form > section.em-fields, .posting-fields > section.em-fields'); },
        init() {
            this.render();
            this.followAnchor();
        },
        render() {
            this.panels.forEach((panel, i) => panel.hidden = !this.all && i !== this.index);
        },
        toggleGuide() {
            this.all = !this.all;
            this.render();
        },
        move(index) {
            this.index = index;
            this.render();
            const heading = this.panels[index].querySelector('h2');
            heading.tabIndex = -1;
            heading.focus({ preventScroll: true });
            this.panels[index].scrollIntoView({ block: 'start' });
        },
        next() {
            const invalid = this.panels[this.index].querySelector(':is(input, select, textarea):invalid');
            if (invalid) return invalid.reportValidity();
            if (!this.last) this.move(this.index + 1);
        },
        submitStep(event) {
            if (this.all || this.last) return;
            event.preventDefault();
            this.next();
        },
        revealInvalid(event) {
            // Browser validation must be able to focus fields outside the current panel.
            if (event.target.closest('section[hidden]')) {
                this.all = true;
                this.render();
            }
        },
        followAnchor() {
            const target = document.getElementById(location.hash.slice(1));
            if (!target) return;
            const index = Array.from(this.panels).findIndex(panel => panel.contains(target));
            if (index < 0) return;
            this.index = index;
            this.render();
            this.$nextTick(() => target.scrollIntoView({ block: 'start' }));
        },
    }));
});
