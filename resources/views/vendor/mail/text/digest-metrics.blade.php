@props(['totals', 'previous', 'followers'])
Activity compared with the previous week
@foreach (\App\Services\EmployerAnalytics::METRICS as $key => [$label])
@php($change = $totals->$key - $previous->$key)
{{ $label }} · {{ number_format($totals->$key) }} ({{ $change > 0 ? '+' : '' }}{{ number_format($change) }})
@endforeach
{{ number_format($followers) }} new {{ Str::plural('company follower', $followers) }}
