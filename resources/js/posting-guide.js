// Keep every field in the original form so switching modes preserves file inputs,
// the live quality checks and the server's single save/validation boundary.
document.addEventListener('alpine:init', () => {
    Alpine.data('postingGuide', (hasErrors, labels) => ({
        labels,
        all: hasErrors,
        index: 0,
        get last() { return this.index === this.labels.length - 1; },
        get panels() { return this.$root.querySelectorAll('form > section.em-fields'); },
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
