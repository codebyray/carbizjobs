<x-mail::message :eyebrow="$verify ? 'Email verification' : 'Account security'" :preheader="$verify ? 'Confirm your email to finish setting up your account.' : 'Use the secure link to choose a new password.'">
@if ($verify)
# Verify your email

Welcome to Car Business Jobs. Confirm your email address to finish setting up your account and open your dashboard.
@elseif ($firstPassword ?? false)
# Recover your account

You can set a password for Car Business Jobs even if you’ve lost access to your sign-in provider. Your two-factor settings stay the same. If you suspect someone has access to a connected account, choose to disconnect social sign-ins during recovery.
@else
# Reset your password

We received a request to reset your Car Business Jobs password. Use the button below to choose a new one.
@endif

<x-mail::button :url="$actionUrl">
{{ $actionText }}
</x-mail::button>

This link expires in {{ $minutes }} minutes. {{ $verify ? 'If you didn’t create an account, you can ignore this email.' : 'If you didn’t request a reset, your password will stay the same.' }}

<x-slot:subcopy>
If the button doesn’t work, copy this link into your browser:

<span class="break-all">{{ $actionUrl }}</span>
</x-slot:subcopy>
</x-mail::message>
