@props(['sections', 'opportunity', 'reviews', 'health', 'checked'])
<table class="digest-stats" width="100%" cellpadding="0" cellspacing="0">
<thead>
<tr><th scope="col">Metric</th><th scope="col" align="right">Week</th><th scope="col" align="right">Change</th></tr>
</thead>
@foreach ($sections as $heading => $metrics)
<tbody>
<tr><th class="digest-followers" colspan="3" scope="rowgroup">{{ $heading }}</th></tr>
@foreach ($metrics as $metric)
<tr>
<th scope="row">{{ $metric['label'] }}</th>
<td align="right"><strong>{{ $metric['value'] }}</strong></td>
<td align="right">{{ $metric['change'] }}</td>
</tr>
@endforeach
@if ($heading === 'Search demand' && $opportunity)
<tr><td colspan="3"><strong>Search gap</strong><br>{{ $opportunity }}</td></tr>
@endif
</tbody>
@endforeach
</table>
<p class="digest-caption">Conversions follow visits through the reporting week’s end. Referrals count separately. @isset($sections['Acquisition and referrals']['signupCost']) Costs cover only campaign dates with recorded spend. @endisset</p>
<p class="digest-caption">Change compares the two completed weeks. Launch invitation and setup progress is current. Rate changes use percentage points (pp). @isset($sections['Upgrade revenue']) Net revenue is gross sales less refunds, before fees. Partner revenue is separate. @endisset</p>
@if ($reviews || $health)
<h2>Current priorities</h2>
<p class="digest-caption">Checked {{ $checked }}</p>
<table class="digest-stats" width="100%" cellpadding="0" cellspacing="0">
@foreach ($reviews as [$label, $count, $url])
<tr><th scope="row"><a href="{{ $url }}">{{ $label }}</a></th><td align="right"><strong>{{ number_format($count) }}</strong></td></tr>
@endforeach
@if ($health)
<tr><td colspan="2" class="digest-followers">
<a href="{{ route('admin.analytics.health') }}"><strong>Platform health</strong></a> · {{ $health['count'] ? $health['count'].' '.Str::plural('warning', $health['count']) : 'No active warnings' }}
@foreach ($health['items'] as $issue)
<br>{{ $issue }}
@endforeach
</td></tr>
@endif
</table>
@endif
