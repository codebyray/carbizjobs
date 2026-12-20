<x-mail::message :eyebrow="$topic" :preheader="$notice['title']">
# {{ $notice['title'] }}

<x-mail::criteria name="Car Business Jobs" :summary="$notice['message']" />

<x-mail::button :url="$actionUrl">{{ $actionText }}</x-mail::button>

<x-slot:subcopy>
[View notifications]({{ route('notifications.index') }}) · [Change notification preferences]({{ route('notifications.preferences') }})
</x-slot:subcopy>
</x-mail::message>
