@props(['job', 'url', 'summary'])
<table width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="job-item">
<a href="{{ $url }}">{{ Str::squish($job->title) }}</a>
<p>{{ Str::squish($job->company) }}</p>
<p>{{ $summary }}</p>
</td>
</tr>
</table>
