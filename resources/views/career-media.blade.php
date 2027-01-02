<section id="workplace" class="careers-media" aria-label="Inside the company" x-data="{ playing: false }">
    <div class="careers-opening-title">
        <h2>Inside {{ $company->name }}</h2>
        @if ($video)
            <button type="button" class="board-button" @click="playing = true; $refs.video.showModal()">
                <flux:icon.play class="size-4"/> Watch introduction
            </button>
            <dialog class="careers-lightbox" x-ref="video" @close="playing = false" @click.self="$el.close()" aria-label="Company introduction">
                <div>
                    <form method="dialog"><strong>Meet {{ $company->name }}</strong><button aria-label="Close video"><flux:icon.x-mark class="size-5"/></button></form>
                    <template x-if="playing">
                        <iframe class="aspect-video w-full" src="{{ $video }}" title="Introduction to {{ $company->name }}" referrerpolicy="strict-origin-when-cross-origin" allowfullscreen></iframe>
                    </template>
                </div>
            </dialog>
        @endif
    </div>
    @if ($photos)
        <div class="careers-photos">
            @foreach ($photos as $photo)
                @php($siteName = App\Support\WorkplaceProfile::photoLabel($company, $photo))
                <button type="button" aria-label="Enlarge photo · {{ $photo['caption'] }}{{ $siteName ? ' · '.$siteName : '' }}" @click="$refs.photo{{ $loop->index }}.showModal()">
                    <img src="{{ $photo['url'] }}" alt="{{ $photo['caption'] }}" loading="lazy">
                    @if ($siteName)<span class="facility-photo-label">{{ $siteName }}</span>@endif
                    <flux:icon.arrows-pointing-out class="size-5"/>
                </button>
                <dialog id="company-photo-{{ $loop->index }}" class="careers-lightbox" x-ref="photo{{ $loop->index }}" @click.self="$el.close()" aria-label="{{ $photo['caption'] }}">
                    <div>
                        <form method="dialog"><strong>{{ $photo['caption'] }}{{ $siteName ? ' · '.$siteName : '' }}</strong><button aria-label="Close photo"><flux:icon.x-mark class="size-5"/></button></form>
                        <img src="{{ $photo['url'] }}" alt="{{ $photo['caption'] }}" loading="lazy">
                    </div>
                </dialog>
            @endforeach
        </div>
    @endif
</section>
