document.addEventListener('alpine:init', () => {
    const dollars = new Intl.NumberFormat('en-US', {style: 'currency', currency: 'USD'});
    const total = (rate, hours) => {
        if (!rate || !hours || !(rate > 0 && rate <= 9999 && hours >= 0 && hours <= 999)) return null;
        // Use integer cents and hundredths of an hour before rounding weekly pay.
        return Math.round(Math.round(rate * 100) * Math.round(hours * 100) / 100);
    };

    Alpine.data('weeklyPay', () => ({
        hourlyRate: '', flatRate: '', hourlyHours: '40', flatHours: '40',
        get hourly() { return total(this.hourlyRate, this.hourlyHours); },
        get flat() { return total(this.flatRate, this.flatHours); },
        money(cents) {
            return cents === null ? '—' : dollars.format(cents / 100);
        },
        get difference() {
            if (this.hourly === null || this.flat === null) return 'Enter both rates and weekly hours to compare.';
            const gap = this.hourly - this.flat;
            if (!gap) return 'Both plans pay the same this week.';
            return (gap > 0 ? 'Hourly' : 'Flat rate') + ' pays ' + this.money(Math.abs(gap)) + ' more this week.';
        },
    }));
});
