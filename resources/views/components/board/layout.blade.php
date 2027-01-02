@props(['livewireBoard' => false])
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    {{ $head }}
    <link rel="icon" href="{{ asset('images/icon.svg') }}">
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=instrument-sans:400,500,600,700&display=swap" rel="stylesheet">
    @vite($livewireBoard
        ? ['resources/css/job-board.css', 'resources/js/job-board.js']
        : ['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="board antialiased">
    <x-environment-banner/>
    {{-- The Livewire board renders this same header with its current search filters. --}}
    @unless ($livewireBoard)
        {{ $skipLink ?? '' }}
        <x-board.header/>
    @endunless
    {{ $slot }}
    @unless ($livewireBoard)
        <x-board.footer/>
    @endunless
    @if ($livewireBoard || request()->routeIs('jobs.listing', 'jobs.partner'))
        <x-board.compare-tray/>
    @elseif (request()->routeIs('companies.index', 'companies.show'))
        <x-board.compare-tray :employers="true"/>
    @endif
    <x-board.feedback/>
    <x-board.toasts/>
    @livewireScripts
</body>
</html>
