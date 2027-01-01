<x-mail::message eyebrow="Account security" preheader="Confirm access to your security settings.">
# Confirm it’s you

Enter this code in the browser where you requested access to your Car Business Jobs security settings.

<x-mail::panel>
**{{ $code }}**
</x-mail::panel>

This code expires in {{ $minutes }} minutes. Never share it with anyone, including support.

If you didn’t request this code, review your active sessions and connected accounts.
</x-mail::message>
