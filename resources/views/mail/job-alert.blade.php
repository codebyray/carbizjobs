<x-mail::message eyebrow="Job alert" preheader="New automotive openings match your saved search.">
# New jobs for you

Here are the latest matches for your {{ $alert->frequency }} alert.

<x-mail::criteria :name="$alert->name" :summary="$summary" />

@foreach ($matches as $match)
<x-mail::job :match="$match" />

@endforeach

<x-mail::button :url="$searchUrl">View all matches</x-mail::button>

<x-slot:subcopy>
You received this email because you created a job alert on Car Business Jobs.

[Manage alerts]({{ route('candidate.alerts.index') }}) · [Unsubscribe from this alert]({{ $unsubscribeUrl }})
</x-slot:subcopy>
</x-mail::message>
