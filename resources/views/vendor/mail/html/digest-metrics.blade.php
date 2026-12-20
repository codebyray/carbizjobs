@props(['totals', 'previous', 'followers'])
<table class="digest-stats" width="100%" cellpadding="0" cellspacing="0">
<thead>
<tr>
<th scope="col">Activity</th>
<th scope="col" align="right">This week</th>
<th scope="col" align="right">Change</th>
</tr>
</thead>
<tbody>
@foreach (\App\Services\EmployerAnalytics::METRICS as $key => [$label])
@php($change = $totals->$key - $previous->$key)
<tr>
<th scope="row">{{ $label }}</th>
<td align="right"><strong>{{ number_format($totals->$key) }}</strong></td>
<td align="right">{{ $change > 0 ? '+' : '' }}{{ number_format($change) }}</td>
</tr>
@endforeach
<tr>
<td colspan="3" class="digest-followers"><strong>{{ number_format($followers) }} new {{ Str::plural('company follower', $followers) }}</strong></td>
</tr>
</tbody>
</table>
<p class="digest-caption">Change compares this week with the previous week.</p>
