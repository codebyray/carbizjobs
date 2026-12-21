<x-mail::message :employer="true" eyebrow="Employer weekly digest" preheader="Your listing activity, new followers and hiring priorities for the week.">
# Your week in hiring

{{ $dates }} · UTC

<x-mail::digest-metrics :totals="$totals" :previous="$previous" :followers="$followers" />

@if ($top->isNotEmpty())
## Top listings

Ranked by outbound clicks, then unique viewers.

@foreach ($top as $job)
<x-mail::digest-row :job="$job" :url="route('employer.analytics', ['listing' => $job->id, 'week' => $week])"
    :summary="number_format($job->clicks).' '.Str::plural('link click', $job->clicks).' · '.number_format($job->viewers).' '.Str::plural('unique viewer', $job->viewers)" />

@endforeach
Link clicks count visits to an external application or job details page. Applications submitted on Car Business Jobs appear on the listing in your dashboard.

@else
We recorded no listing activity this week.
@endif

@if ($expiring->isNotEmpty())
## Expiring in the next 7 days

@foreach ($expiring as $job)
<x-mail::digest-row :job="$job" :url="route('employer.listings.show', $job->id)"
    :summary="'Closes '.$job->expires_at->setTimezone('America/New_York')->format('M j \a\t g:i a T')" />

@endforeach
Still hiring? Once a listing expires, you can renew it for another {{ \App\Models\JobListing::termDays() }} days free.

@endif
@if ($tips)
## Recommended improvements

@foreach ($tips as $tip)
<x-mail::digest-row :job="(object) $tip" :url="route('employer.listings.show', $tip['id']).'#quality'" :summary="$tip['advice']" />

@endforeach
@endif
<x-mail::button :url="$actionUrl">{{ $actionText }}</x-mail::button>

<x-slot:subcopy>
You’re receiving this weekly digest for your Car Business Jobs employer account.

[Manage notification preferences]({{ route('notifications.preferences') }})
</x-slot:subcopy>
</x-mail::message>
