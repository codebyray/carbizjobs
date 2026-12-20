@php($delta = $metric['total'] - $metric['previous'])
@php($direction = ($reverse ?? false) ? -$delta : $delta)
<b @class(['up' => $direction > 0, 'down' => $direction < 0]) title="Previous period · {{ number_format($metric['previous']) }}">{{ $delta > 0 ? '+' : '' }}{{ number_format($delta) }}</b>
