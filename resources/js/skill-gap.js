// Keep hypothetical qualifications local to this page. Only actual gaps reach the browser.
document.addEventListener('alpine:init', () => {
    Alpine.data('skillGap', (gaps) => ({
        selected: [],
        years: '',
        filter: 'all',
        projected(id) {
            const gap = gaps[id];
            return !!gap && gap.years <= Number(this.years)
                && gap.credentials.every(key => this.selected.includes(key));
        },
        get additional() {
            return Object.keys(gaps).filter(id => this.projected(id)).length;
        },
        preview(id) {
            this.selected = [...gaps[id].credentials];
            this.years = gaps[id].years ? String(gaps[id].years) : '';
            this.filter = 'additional';
        },
        reset() {
            this.selected = [];
            this.years = '';
            this.filter = 'all';
        },
    }));
});
