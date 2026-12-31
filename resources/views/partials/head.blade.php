<meta charset="utf-8" />
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="viewport" content="width=device-width, initial-scale=1.0{{ ($installable ?? false) ? ', viewport-fit=cover' : '' }}" />
@if ($installable ?? false)
    <link rel="manifest" href="{{ route('portal.manifest', absolute: false) }}" />
    <link rel="apple-touch-icon" sizes="180x180" href="/images/portal-180.png" />
    <meta name="theme-color" content="#071529" />
    <meta name="mobile-web-app-capable" content="yes" />
    <meta name="apple-mobile-web-app-capable" content="yes" />
    <meta name="apple-mobile-web-app-title" content="CarBizJobs" />
@endif

<title>
    {{ filled($title ?? null) ? $title.' - '.config('app.name', 'Laravel') : config('app.name', 'Laravel') }}
</title>

<link rel="icon" href="{{ asset('images/icon.svg') }}" type="image/svg+xml">
<link rel="preconnect" href="https://fonts.bunny.net">
<link href="https://fonts.bunny.net/css?family=instrument-sans:400,500,600,700&display=swap" rel="stylesheet" />

@vite(['resources/css/app.css', 'resources/js/app.js'])
@if ($useAppearance ?? true)
    <script>
        // Flux clears its preference for System. Only set the default on the first visit.
        try {
            if (!localStorage.getItem('cbj.appearance-initialized')) {
                if (!localStorage.getItem('flux.appearance')) {
                    localStorage.setItem('flux.appearance', 'light');
                }
                localStorage.setItem('cbj.appearance-initialized', '1');
            }
        } catch {}
    </script>
    @fluxAppearance
@else
    {{-- Keep the split sign-in pages light without letting Flux clear the portal preference. --}}
    <script>window.Flux = { applyAppearance() {} };</script>
@endif
