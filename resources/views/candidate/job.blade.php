<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <x-board.meta :title="$title" :description="$description" :canonical="$job->publicUrl()" :indexable="$indexable" />
    @if ($posting)
        <script type="application/ld+json">{!! Illuminate\Support\Js::encode($posting) !!}</script>
    @endif
    <link rel="icon" href="{{ asset('images/icon.svg') }}">
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=instrument-sans:400,500,600,700&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="board antialiased">
    <a href="#listing" class="sr-only focus:not-sr-only">Skip to job</a>
    <x-board.header :departments="$departments"/>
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
    <x-board.footer/>
    @livewireScripts
</body>
</html>
