<x-mail::message eyebrow="Support" :preheader="$pending ? 'Confirm your email to send your request.' : 'Open your private support conversation.'">
# {{ $pending ? 'Confirm your request' : 'Support request '.$number }}

@if ($pending)
Confirm your email to send request **{{ $number }}** to our support team.
@elseif ($update ?? null)
{{ $update }}
@else
Follow the link to read the latest updates and reply to request **{{ $number }}**.
@endif

<x-mail::button :url="$actionUrl">
{{ $actionText }}
</x-mail::button>

This single-use link expires in {{ $minutes }} minutes. Keep it private. If you didn’t request support, you can ignore this email.

<x-slot:subcopy>
If the button doesn’t work, copy this link into your browser.

<span class="break-all">{{ $actionUrl }}</span>
</x-slot:subcopy>
</x-mail::message>
