const pad = value => String(value).padStart(2, '0');
const dateKey = day => [day.getFullYear(), pad(day.getMonth() + 1), pad(day.getDate())].join('-');
const monthName = new Intl.DateTimeFormat('en-US', { month: 'long', year: 'numeric' });
const dayName = new Intl.DateTimeFormat('en-US', { dateStyle: 'full' });

// Keep local wall times intact. The server applies the interview's time zone and checks DST.
document.addEventListener('alpine:init', () => {
    Alpine.data('interviewSlot', () => ({
        period: 'AM',
        month: new Date(),
        today: '',
        selected: '',
        hour: '09',
        minute: '00',
        meridiem: 'AM',
        zone: '',
        setup() {
            const slot = this.$refs.slot;
            const initial = slot.value;
            slot.type = 'hidden';
            if (initial) {
                const [date, time] = initial.split('T');
                const [hour, minute] = time.split(':');
                this.set(date, pad(+hour % 12 || 12), minute, +hour >= 12 ? 'PM' : 'AM');
            }
        },
        set(date, hour, minute, period) {
            const [year, month, day] = date.split('-');
            this.period = period;
            this.$refs.text.value = month + '/' + day + '/' + year + ' ' + hour + ':' + minute;
            this.sync();
        },
        sync() {
            const input = this.$refs.text;
            const parts = input.value.match(/^(\d\d)\/(\d\d)\/(\d{4}) (\d\d):(\d\d)$/);
            let value = '';
            if (parts) {
                const [, month, day, year, hour, minute] = parts;
                const date = year + '-' + month + '-' + day;
                if (dateKey(new Date(+year, month - 1, +day)) === date && +hour >= 1 && +hour <= 12 && +minute < 60) {
                    value = date + 'T' + pad(+hour % 12 + (this.period === 'PM' ? 12 : 0)) + ':' + minute;
                }
            }
            input.setCustomValidity(input.value && !value ? 'Enter a valid date and time, for example 04/25/2027 02:30.' : '');
            this.$refs.slot.value = value;
        },
        type(event) {
            const input = event.target;
            const raw = input.value;
            if (/[ap]m?$/i.test(raw)) this.period = /pm?$/i.test(raw) ? 'PM' : 'AM';
            const before = raw.slice(0, input.selectionStart).replace(/\D/g, '').length;
            const digits = raw.replace(/\D/g, '').slice(0, 12);
            let text = '';
            let caret = 0;
            for (let i = 0; i < digits.length; i++) {
                text += ({2:'/', 4:'/', 8:' ', 10:':'}[i] ?? '') + digits[i];
                if (i < before) caret = text.length;
            }
            input.value = text;
            input.setSelectionRange(caret, caret);
            this.sync();
        },
        backspace(event) {
            const input = event.target;
            const pos = input.selectionStart;
            if (pos === input.selectionEnd && pos > 1 && /\D/.test(input.value[pos - 1])) {
                input.setSelectionRange(pos - 2, pos);
            }
        },
        openPicker() {
            const timezone = this.$refs.slot.form.elements.timezone;
            this.zone = timezone?.value || this.$root.dataset.zone;
            const now = new Date();
            this.today = this.zone
                ? new Intl.DateTimeFormat('sv-SE', { timeZone: this.zone, year: 'numeric', month: '2-digit', day: '2-digit' }).format(now)
                : dateKey(now);
            const [date, time] = this.$refs.slot.value.split('T');
            const [mm, dd, yyyy] = this.$refs.text.value.slice(0, 10).split('/');
            const typed = yyyy + '-' + mm + '-' + dd;
            this.selected = date || (dateKey(new Date(+yyyy, mm - 1, +dd)) === typed ? typed : '');
            const [year, month] = (this.selected || this.today).split('-');
            this.month = new Date(+year, month - 1, 1);
            this.hour = time ? pad(+time.slice(0, 2) % 12 || 12) : '09';
            this.minute = time?.slice(3) || '00';
            this.meridiem = this.period;
            this.$refs.picker.showModal();
        },
        get title() { return monthName.format(this.month); },
        move(delta) {
            this.month = new Date(this.month.getFullYear(), this.month.getMonth() + delta, 1);
        },
        get calendar() {
            const year = this.month.getFullYear();
            const month = this.month.getMonth();
            return Array.from({length: new Date(year, month + 1, 0).getDate()}, (_, i) => {
                const day = new Date(year, month, i + 1);
                return {key: dateKey(day), label: dayName.format(day), number: i + 1, column: day.getDay() + 1};
            });
        },
        apply() {
            this.set(this.selected, this.hour, this.minute, this.meridiem);
            this.$refs.picker.close();
        },
    }));
});
