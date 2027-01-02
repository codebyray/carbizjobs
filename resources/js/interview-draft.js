document.addEventListener('alpine:init', () => {
    Alpine.data('interviewDraft', (templates = {}) => ({
        templates,
        message: '',
        selected: '',
        insert(value) {
            const field = this.$refs.draft;
            if (!value) return;
            if (field.value.includes(value)) {
                this.message = 'Already in your draft.';
                return;
            }
            const updated = field.value.trim() ? field.value + '\n\n' + value : value;
            if (updated.length > field.maxLength) {
                this.message = 'There is not enough room. Shorten your draft first.';
                return;
            }
            field.value = updated;
            field.dispatchEvent(new Event('input', { bubbles: true }));
            field.focus();
            field.setSelectionRange(updated.length, updated.length);
            this.message = 'Added to your draft. Save to keep your changes.';
        },
        async copy() {
            const field = this.$refs.draft;
            if (!field.value.trim()) {
                this.message = 'Write a message first.';
                return;
            }
            try {
                await navigator.clipboard.writeText(field.value);
                this.message = 'Copied to clipboard.';
            } catch {
                field.focus();
                field.select();
                this.message = 'Message selected. Use your device’s copy command.';
            }
        },
    }));
});
