<dialog class="account-dialog" aria-labelledby="admin-confirm-title" aria-describedby="admin-confirm-subject"
    x-data="{
        form: null, button: null, label: '', subject: '', approved: false,
        review(event) {
            const form = event.target
            if (!form.matches('form[data-confirm]') || (this.approved && this.form === form)) return
            event.preventDefault()
            event.stopImmediatePropagation()
            this.form = form
            this.button = event.submitter
            this.label = this.button?.textContent.trim() || 'Save changes'
            this.subject = form.dataset.confirm
            this.$root.showModal()
        },
        proceed() {
            this.$root.close()
            this.approved = true
            try { this.form.requestSubmit(this.button) } finally { this.approved = false }
        }
    }"
    @submit.window.capture="review($event)">
    <header>
        <span class="user-avatar"><flux:icon.shield-check class="size-6"/></span>
        <h2 id="admin-confirm-title" x-text="label + '?'"></h2>
        <button type="button" aria-label="Close" @click="$root.close()"><flux:icon.x-mark class="size-5"/></button>
    </header>
    <div class="dialog-content">
        <strong class="dialog-account" id="admin-confirm-subject" x-text="subject"></strong>
    </div>
    <footer>
        <button type="button" class="em-btn" autofocus @click="$root.close()">Cancel</button>
        <button type="button" class="em-btn primary" :class="{ restrict: button?.classList.contains('danger') }" @click="proceed()" x-text="label"></button>
    </footer>
</dialog>
