document.addEventListener('alpine:init', () => {
    Alpine.data('platformChart', (metrics, dates, split) => ({
        selected: null,
        point: null,
        ceiling: 4,
        empty: true,
        init() {
            const keys = Object.keys(metrics);
            this.select(keys.find(key => metrics[key].total > 0) ?? keys[0]);
        },
        select(key) {
            this.selected = key;
            this.point = null;
            const peak = Math.max(...this.metric.points.map(([a, b]) => split ? a + b : Math.max(a, b)));
            this.empty = peak === 0;
            this.ceiling = Math.max(4, Math.ceil(peak / 4) * 4);
        },
        get metric() {
            return metrics[this.selected];
        },
        get values() {
            if (this.point !== null) return this.metric.points[this.point];
            return split ? [this.metric.direct, this.metric.imported] : [this.metric.total, this.metric.previous];
        },
        get caption() {
            if (this.point === null) return this.metric.caption ?? 'Period totals';
            const day = dates[this.point + this.metric.points.length];
            return split ? day : day + ' vs ' + dates[this.point];
        },
        tick(i) {
            const count = this.ceiling * i / 4;
            return count.toLocaleString('en-US', { notation: count > 9999 ? 'compact' : 'standard' });
        },
    }));
});
