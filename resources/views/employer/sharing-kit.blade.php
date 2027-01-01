@php($isEvent = $art['kind'] === 'event')
<div data-job-kit class="grid min-w-0 items-start gap-x-5 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.2fr)]">
    <script type="application/json" data-kit-data>{!! Illuminate\Support\Js::encode($art) !!}</script>
    <div class="min-w-0">
        <section class="em-card em-fields">
            <h2>Share the {{ $isEvent ? 'event' : 'opening' }}</h2>
            @if ($art['test'])
                <p class="em-kicker">Test environment · Use these links and graphics for testing only</p>
            @endif
            <label>Where will you share it?
                <select name="channel">
                    @foreach ($art['channels'] as $key => $label)
                        <option value="{{ $key }}">{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label>Tracked link
                <input data-kit-link readonly value="{{ $art['urls']['link'] }}">
            </label>
            <label>Suggested post
                <textarea data-kit-post rows="4" readonly></textarea>
            </label>
            <div class="em-row">
                <button class="em-btn primary" data-copy-field="link"><flux:icon.link class="size-4"/> Copy link</button>
                <button class="em-btn" data-copy-field="post"><flux:icon.clipboard-document class="size-4"/> Copy post</button>
                <button class="em-btn" data-kit-share hidden><flux:icon.share class="size-4"/> Share</button>
            </div>
            <div class="em-row text-sm">
                <span>Open in</span>
                <a class="em-link" target="_blank" rel="noopener noreferrer" href="https://www.linkedin.com/sharing/share-offsite/?url={{ rawurlencode($art['urls']['linkedin']) }}">LinkedIn ↗</a>
                <a class="em-link" target="_blank" rel="noopener noreferrer" href="https://www.facebook.com/sharer/sharer.php?u={{ rawurlencode($art['urls']['facebook']) }}">Facebook ↗</a>
                <a class="em-link" href="mailto:?subject={{ rawurlencode($art['title'].' at '.$art['company']) }}&amp;body={{ rawurlencode($art['urls']['email']) }}">Email ↗</a>
            </div>
            <small>Each shortcut uses its own tracking link. @if ($isEvent) Re-download graphics if the event details change. @else Employee referrals measure job traffic only and do not award membership credits. @endif</small>
        </section>
        <section class="em-card em-fields">
            <div class="flex flex-wrap items-center gap-4">
                <img class="size-28 rounded-lg" src="{{ $art['codes']['qr'] }}" alt="QR code for {{ $art['title'] }}">
                <div class="min-w-0 flex-1 basis-44">
                    <h2>Standalone QR code</h2>
                    <p class="mt-1 mb-3 text-sm">For signage, business cards and events.</p>
                    <a class="em-btn compact primary" href="{{ $art['codes']['qr'] }}" download="{{ $art['kind'] }}-{{ $art['id'] }}-qr.png"><flux:icon.arrow-down-tray class="size-4"/> Download QR</a>
                </div>
            </div>
        </section>
    </div>
    <section class="em-card em-fields min-w-0">
        <h2>Graphics &amp; {{ $isEvent ? 'event' : 'hiring' }} flyer</h2>
        <div class="em-pair">
            <label>Format
                <select name="format">
                    <option value="square">Square · 1080 × 1080</option>
                    <option value="wide">Landscape · 1200 × 630</option>
                    <option value="flyer">Flyer · US Letter</option>
                </select>
            </label>
            <label>Design
                <select name="theme"><option value="midnight">Midnight blue</option><option value="light">Light</option></select>
            </label>
        </div>
        <canvas class="mx-auto block h-auto w-full max-w-[485px] rounded-lg border border-[var(--line)]" aria-label="Preview for {{ $art['title'] }}" role="img"></canvas>
        <p class="text-sm" data-kit-status role="status">Preparing your preview…</p>
        <div class="em-row">
            <button class="em-btn primary" data-kit-download disabled><flux:icon.arrow-down-tray class="size-4"/> Download PNG</button>
            <button class="em-btn" data-kit-print disabled><flux:icon.printer class="size-4"/> Print flyer / Save PDF</button>
        </div>
    </section>
</div>
