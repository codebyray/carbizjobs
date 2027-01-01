@props(['search', 'status', 'statuses', 'live' => false, 'companies' => false])
@php($placeholder = $companies ? 'Company, website or owner email' : 'Job title, company or city')
<form {{ $attributes->class('portal-filter') }} method="GET" role="search">
    <label>
        <flux:icon.magnifying-glass class="size-5"/>
        <input type="search" name="q" aria-label="Search by {{ strtolower($placeholder) }}" placeholder="{{ $placeholder }}" maxlength="100" value="{{ $search }}">
    </label>
    <select name="status" aria-label="Filter by status">
        <option value="">All statuses</option>
        @unless ($companies)
            <option value="live" @selected($live)>Live on board</option>
        @endunless
        @foreach ($statuses as $option)
            <option value="{{ $option->value }}" @selected($status === $option)>{{ $companies ? ucfirst($option->value) : $option->label() }}</option>
        @endforeach
    </select>
    <button class="em-btn primary" type="submit">Filter</button>
    @if ($status || $live || $search !== '')
        <a href="{{ $attributes->get('action', url()->current()) }}" class="em-link">Reset</a>
    @endif
</form>
