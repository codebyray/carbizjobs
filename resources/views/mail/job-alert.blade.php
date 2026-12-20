<x-mail::message eyebrow="Job alert" preheader="See the latest automotive openings.">
# New jobs for you

Here are the latest matches for your {{ $alert->frequency }} alert.

<x-mail::criteria :name="$following ? $matches[0]['company'] : $alert->name" :summary="$summary" />

@foreach ($matches as $match)
<x-mail::job :match="$match" />

@endforeach

<x-mail::button :url="$searchUrl">{{ $following ? 'View all openings' : 'View all matches' }}</x-mail::button>

<x-slot:subcopy>
@if ($following)
You received this email because you follow this employer on Car Business Jobs.

[Manage followed employers]({{ route('candidate.following.index') }}) · [Pause updates for this employer]({{ $unsubscribeUrl }})
@else
You received this email because you created a job alert on Car Business Jobs.

[Manage alerts]({{ route('candidate.alerts.index') }}) · [Unsubscribe from this alert]({{ $unsubscribeUrl }})
@endif
</x-slot:subcopy>
</x-mail::message>
