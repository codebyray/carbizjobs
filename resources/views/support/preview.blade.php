<dialog id="{{ $previewId ?? 'ticket-preview' }}" class="support-preview" aria-labelledby="preview-name" aria-describedby="preview-details">
    <header>
        <div class="min-w-0 flex-1">
            <div class="em-kicker">{{ $previewTitle ?? 'Attachment preview' }}</div>
            <h2 id="preview-name"></h2>
            <small id="preview-details"></small>
        </div>
        <form method="dialog">
            <button class="em-btn" aria-label="Close preview" autofocus><flux:icon.x-mark class="size-5"/></button>
        </form>
    </header>
    <div class="support-viewer"></div>
    <footer>
        <form method="dialog"><button class="em-btn">Close</button></form>
        <a class="em-btn primary" download><flux:icon.arrow-down-tray class="size-4"/> Download</a>
    </footer>
</dialog>
