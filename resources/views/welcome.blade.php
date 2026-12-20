<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @php
        $heading = isset($department) ? $department->name.' jobs' : null;
    @endphp
    <x-board.meta
        :title="$heading ? $heading.' in the automotive industry' : (request()->routeIs('home') ? 'Automotive jobs across the U.S.' : 'Search automotive jobs by city, pay and department')"
        :description="$heading ? 'Explore '.$heading.' at dealerships and auto shops across the US. Filter by location, pay and work arrangement.' : 'Find automotive jobs in sales, service, parts and more. Search by job title, dealership, city or ZIP and apply directly with employers.'"
        :canonical="isset($department) ? route('jobs.department', $department->slug) : route(request()->route()->getName())"
        :indexable="!request()->query() && ($hasOpenings ?? true)" />
    <link rel="icon" href="{{ asset('images/icon.svg') }}">
    @if (request()->routeIs('home'))
        <link rel="preload" href="{{ asset('images/automotive.webp') }}" as="image">
    @endif
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=instrument-sans:400,500,600,700&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="board antialiased">
    <livewire:job-board :all-jobs="request()->routeIs('jobs.index', 'jobs.department')" :department-slug="$department->slug ?? null" />
    @livewireScripts
</body>
</html>
