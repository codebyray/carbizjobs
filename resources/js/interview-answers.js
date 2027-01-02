document.addEventListener('alpine:init', () => {
    Alpine.data('answerPicker', (endpoint, target) => ({
        choices: [],
        text: '',
        message: '',
        loading: false,
        async load() {
            if (this.loading) return;
            this.text = '';
            this.choices = [];
            this.message = 'Loading your library…';
            this.loading = true;
            try {
                const response = await fetch(endpoint, { headers: { Accept: 'application/json' }, cache: 'no-store' });
                if (!response.ok) throw new Error();
                this.choices = await response.json();
                this.message = this.choices.length ? '' : 'Your library is empty. Save an example to reuse it here.';
            } catch {
                this.message = 'Could not open your library. Close and reopen this section to try again.';
            } finally {
                this.loading = false;
            }
        },
        async preview(url) {
            this.text = '';
            this.message = '';
            if (!url) return;
            this.loading = true;
            this.message = 'Loading example…';
            try {
                const response = await fetch(url, { headers: { Accept: 'application/json' }, cache: 'no-store' });
                if (!response.ok) throw new Error();
                this.text = (await response.json()).text;
                this.message = 'Only this text will be added. Your saved example will stay unchanged.';
            } catch {
                this.message = 'This example is unavailable. Reopen the list to refresh your library.';
            } finally {
                this.loading = false;
            }
        },
        append() {
            const field = this.$root.closest('form').elements.namedItem(target);
            const updated = field.value ? field.value + '\n\n' + this.text : this.text;
            if (updated.length > field.maxLength) {
                this.message = 'There is not enough room. Shorten your draft or copy part of the example below.';
                return;
            }
            field.value = updated;
            field.dispatchEvent(new Event('input', { bubbles: true }));
            this.$root.open = false;
            field.focus();
            field.setSelectionRange(updated.length, updated.length);
        },
    }));
});
