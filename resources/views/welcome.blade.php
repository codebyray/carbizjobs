<x-board.layout :livewire-board="true">
    <x-slot:head>
        @php
            $topic = $category ?? $department;
            $heading = $topic ? $topic->name.' jobs' : null;
        @endphp
        <x-board.meta
            :title="$heading ? $heading.' in the automotive industry' : (request()->routeIs('home') ? 'Automotive jobs across the U.S.' : 'Search automotive jobs by city, pay and department')"
            :description="$heading ? 'Explore '.$heading.' at dealerships and auto shops across the US. Filter by location, pay and work arrangement.' : 'Find automotive jobs in sales, service, parts and more. Search by job title, dealership, city or ZIP and apply directly with employers.'"
            :canonical="route(request()->route()->getName(), $topic?->slug ?? [])"
            :indexable="$indexable" />
        @if ($breadcrumbs && $indexable && config('app.public_indexing'))
            <script type="application/ld+json">{!! Illuminate\Support\Js::encode(['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => $breadcrumbs]) !!}</script>
        @endif
        @if (request()->routeIs('home'))
            <link rel="preload" href="{{ asset('images/automotive.webp') }}" as="image" type="image/webp" fetchpriority="high">
        @endif
    </x-slot:head>

    <livewire:job-board :all-jobs="!request()->routeIs('home')" :department-slug="$department->slug ?? null"
        :category-slug="$category->slug ?? null" :breadcrumbs="$breadcrumbs" />
    <x-board.report-dialog/>
</x-board.layout>
