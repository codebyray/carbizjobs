@php
    $title = isset($companies) ? 'Companies' : 'Job listings';
    $records = $companies ?? $listings;
@endphp
<x-employer.layout :title="$title">
    <a class="em-link" href="{{ route('admin.dashboard') }}">← Review queue</a>
    <div class="em-heading">
        <h1>{{ $title }}</h1>
        <p>{{ $records->total() }} {{ Str::plural('result', $records->total()) }}</p>
    </div>
    <form method="GET" class="em-fields em-card">
        <div class="grid gap-4 sm:grid-cols-[2fr_1fr_auto] sm:items-end">
            <label>Search
                <input type="search" name="q" maxlength="100" value="{{ $search }}"
                    placeholder="{{ isset($companies) ? 'Company, website or owner email' : 'Job title, company or city' }}">
            </label>
            <label>Status
                <select name="status">
                    <option value="">All statuses</option>
                    @foreach ($statuses as $option)
                        <option value="{{ $option->value }}" @selected($option === $status)>{{ isset($companies) ? ucfirst($option->value) : $option->label() }}</option>
                    @endforeach
                </select>
            </label>
            <div class="em-row">
                <button class="em-btn primary" type="submit">Filter</button>
                <a href="{{ url()->current() }}" class="hover:underline">Reset</a>
            </div>
        </div>
    </form>
    @isset($companies)
        <x-admin.companies :companies="$companies"/>
    @else
        <x-admin.listings :jobs="$listings"/>
    @endisset
    {{ $records->links() }}
</x-employer.layout>
