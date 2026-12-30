<x-board.layout :livewire-board="true">
    <x-slot:head>
        @php
            $heading = isset($department) ? $department->name.' jobs' : null;
        @endphp
        <x-board.meta
            :title="$heading ? $heading.' in the automotive industry' : (request()->routeIs('home') ? 'Automotive jobs across the U.S.' : 'Search automotive jobs by city, pay and department')"
            :description="$heading ? 'Explore '.$heading.' at dealerships and auto shops across the US. Filter by location, pay and work arrangement.' : 'Find automotive jobs in sales, service, parts and more. Search by job title, dealership, city or ZIP and apply directly with employers.'"
            :canonical="isset($department) ? route('jobs.department', $department->slug) : route(request()->route()->getName())"
            :indexable="!request()->query() && ($hasOpenings ?? true)" />
        @if (request()->routeIs('home'))
            <link rel="preload" href="{{ asset('images/automotive.webp') }}" as="image" type="image/webp" fetchpriority="high">
        @endif
    </x-slot:head>

    <livewire:job-board :all-jobs="request()->routeIs('jobs.index', 'jobs.department')" :department-slug="$department->slug ?? null" />
    <x-board.report-dialog/>
</x-board.layout>
