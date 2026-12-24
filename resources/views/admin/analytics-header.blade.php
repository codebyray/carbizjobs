<div class="em-heading">
    <div>
        <h1>{{ $heading }}</h1>
        <p>{{ $start->format($start->year === $end->year ? 'M j' : 'M j, Y') }} – {{ $end->format('M j, Y') }} UTC · Compared with the prior {{ $days }} days</p>
    </div>
    <nav class="analytics-period" aria-label="Reporting period">
        @foreach ([7, 30, 90] as $length)
            <a href="{{ route(request()->route()->getName(), ['days' => $length] + ($periodFilters ?? [])) }}{{ $periodAnchor ?? '' }}" @if ($length === $days) aria-current="page" @endif>{{ $length }} days</a>
        @endforeach
    </nav>
</div>
@include('admin.analytics-tabs')
