<x-board.layout>
    <x-slot:head>
        <x-board.meta :title="$title" :description="$description" :canonical="$job->publicUrl()" :indexable="$indexable" />
        @if ($posting)
            <script type="application/ld+json">{!! Illuminate\Support\Js::encode($posting) !!}</script>
        @endif
    </x-slot:head>

    <x-slot:skipLink><a href="#listing" class="sr-only focus:not-sr-only">Skip to job</a></x-slot:skipLink>
    <main id="listing" class="listing">
        <x-board.job :job="$job" standalone>
            @if ($related->isNotEmpty())
                <section class="listing-panel listing-related">
                    <h2>Similar openings</h2>
                    @foreach ($related as $opening)
                        <a data-impression="related:{{ $opening->id }}" href="{{ $opening->publicUrl('related') }}">
                            <div>
                                <strong>{{ $opening->title }}</strong>
                                <p>{{ $opening->publicCompanyName() }} · {{ $opening->city ? $opening->city.', '.$opening->state_code : 'Remote' }}</p>
                            </div>
                            <flux:icon.arrow-right class="size-4"/>
                        </a>
                    @endforeach
                </section>
            @endif
            @if ($links)
                <nav class="listing-more" aria-label="Explore more jobs">
                    <h2>Explore more jobs</h2>
                    @foreach ($links as $url => $label)
                        <a href="{{ $url }}">{{ $label }}</a>
                    @endforeach
                </nav>
            @endif
        </x-board.job>
    </main>
    <x-board.report-dialog/>
    <x-board.footer/>
</x-board.layout>
