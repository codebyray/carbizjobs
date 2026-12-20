@props(['match'])
<table width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="job-item">
<a href="{{ $match['url'] }}">{{ $match['title'] }}</a>
<p>{{ $match['company'] }} · {{ $match['place'] }}</p>
@if ($match['source'])
<p class="job-via">via {{ $match['source'] }}{{ $match['affiliate'] ? ' · Sponsored. We may earn a referral fee.' : '' }}</p>
@endif
</td>
</tr>
</table>
