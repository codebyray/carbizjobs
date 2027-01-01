<x-mail::message eyebrow="Professional references" preheader="A private message from Car Business Jobs">
@if ($pending)
# Would you provide a reference?

<strong>{{ $candidate }}</strong> has asked you for a professional reference. If you know their work, you can write a short statement. The candidate can read it and share it with individual approved employers they’re connected with. Your email address stays private.

No account is needed. You can decline or ignore this request. The link expires on {{ $expires }}.
@else
# Thank you for providing a reference

Your reference for <strong>{{ $candidate }}</strong> has been submitted. Keep this email to withdraw consent at any time. Withdrawing removes your statement and stops further access on Car Business Jobs.
@endif

<x-mail::button :url="$actionUrl">
{{ $actionText }}
</x-mail::button>

Please don’t forward this private link.

<x-slot:subcopy>
If the button doesn’t work, copy this link into your browser.

<span class="break-all">{{ $actionUrl }}</span>
</x-slot:subcopy>
</x-mail::message>
