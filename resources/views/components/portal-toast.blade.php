@props(['message' => null, 'error' => false])
<div @class(['portal-toast', 'is-error' => $error])
    role="{{ $error ? 'alert' : 'status' }}" aria-atomic="true"
    x-data="{ visible: true, timer: null,
        pause() { clearTimeout(this.timer) },
        resume() {
            this.pause()
            if (!this.$el.matches(':hover, :focus-within')) {
                this.timer = setTimeout(() => this.visible = false, {{ $error ? 9000 : 5000 }})
            }
        },
        destroy() { this.pause() }
    }"
    x-init="resume()" :hidden="!visible"
    @mouseenter="pause()" @mouseleave="resume()" @focusin="pause()" @focusout="$nextTick(() => resume())">
    <flux:icon :icon="$error ? 'exclamation-circle' : 'check-circle'" class="size-6"/>
    <span>{{ $message ?? $slot }}</span>
    <button type="button" aria-label="Dismiss notification" @click="visible = false"><flux:icon.x-mark class="size-5"/></button>
</div>
