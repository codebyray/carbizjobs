@php
    $title = isset($companies) ? 'Companies' : 'Job listings';
    $records = $companies ?? $listings;
@endphp
<x-employer.layout :title="$title">
    <div class="em-heading">
        <div>
            <h1>{{ $title }}</h1>
            <p>{{ isset($companies) ? 'Review company profiles and check their listings.' : 'Review submissions and manage published jobs.' }}</p>
        </div>
        <p>{{ $records->total() }} {{ Str::plural('result', $records->total()) }}</p>
    </div>
    <x-portal.filter class="em-card" :search="$search" :status="$status" :statuses="$statuses"
        :companies="isset($companies)" :live="$live ?? false"/>
    @isset($companies)
        <x-admin.companies :companies="$companies"/>
    @else
        <x-admin.listings :jobs="$listings"/>
    @endisset
    {{ $records->links() }}
</x-employer.layout>
