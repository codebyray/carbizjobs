<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Automotive jobs across the U.S. | Car Business Jobs</title>
    <meta name="description" content="Find automotive jobs in sales, service, parts and more. Search by job title, dealership, city or ZIP and apply directly with employers.">
    <link rel="icon" href="{{ asset('images/icon.svg') }}">
    <link rel="preload" href="{{ asset('images/automotive.webp') }}" as="image">
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=instrument-sans:400,500,600,700&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="board antialiased">
    <livewire:job-board :all-jobs="request()->routeIs('jobs.index')" />
    @livewireScripts
</body>
</html>
