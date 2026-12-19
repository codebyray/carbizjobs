document.addEventListener('alpine:init', () => {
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
