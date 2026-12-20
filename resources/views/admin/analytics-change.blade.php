@php($delta = $metric['total'] - $metric['previous'])
<b @class(['up' => $delta > 0, 'down' => $delta < 0]) title="Previous period · {{ number_format($metric['previous']) }}">{{ $delta > 0 ? '+' : '' }}{{ number_format($delta) }}</b>
