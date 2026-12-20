<x-mail::message eyebrow="Account status" :preheader="$notice['title']">
# {{ $notice['title'] }}

<x-mail::criteria name="Car Business Jobs" :summary="$notice['message']" />

@if ($notice['route'] === 'login')
<x-mail::button :url="route('login')">Sign in</x-mail::button>
@else
<x-mail::button :url="route('guest.support.create', ['category' => 'appeal'])">Appeal this decision</x-mail::button>
@endif
</x-mail::message>
