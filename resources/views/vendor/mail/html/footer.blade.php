@props(['employer' => false, 'admin' => false])
<tr>
<td>
<table class="footer" align="center" width="620" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="content-cell" align="center">
{{ Illuminate\Mail\Markdown::parse($slot) }}
@if ($admin)
<p class="footer-links">
<a href="{{ route('admin.dashboard') }}">Admin dashboard</a>
<span aria-hidden="true"> &nbsp;•&nbsp; </span>
<a href="{{ route('admin.analytics') }}">Platform analytics</a>
</p>
@else
<p class="footer-description">{{ $employer ? 'Reach automotive professionals across the US.' : 'Find your next role at a dealership or auto shop in the US.' }}</p>
<p class="footer-links">
@if ($employer)
<a href="{{ route('employer.analytics') }}">Analytics</a>
@else
<a href="{{ route('jobs.index') }}">Browse jobs</a>
@endif
<span aria-hidden="true"> &nbsp;•&nbsp; </span>
<a href="{{ route($employer ? 'employer.listings.index' : 'dashboard') }}">{{ $employer ? 'Manage listings' : 'My account' }}</a>
<span aria-hidden="true"> &nbsp;•&nbsp; </span>
<a href="{{ route('home') }}">Car Business Jobs</a>
</p>
@endif
</td>
</tr>
</table>
</td>
</tr>
