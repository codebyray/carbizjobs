<x-mail::message :admin="true" eyebrow="Weekly administrator digest" preheader="Last week’s job board results and your current priorities.">
# Your week on the job board

{{ $dates }} · UTC

<x-mail::admin-summary :sections="$sections" :opportunity="$opportunity" :reviews="$reviews" :health="$health" :checked="$checked" />

<x-mail::button :url="$actionUrl">{{ $actionText }}</x-mail::button>

<x-slot:subcopy>
You receive this digest as a Car Business Jobs administrator.

[Manage notification preferences]({{ route('notifications.preferences') }})
</x-slot:subcopy>
</x-mail::message>
