<x-mail::message eyebrow="Early access" preheader="Your invitation to Car Business Jobs is ready.">
# You’re invited to Car Business Jobs

@if ($role === 'employer')
Create an employer account to post automotive jobs and manage applications with your hiring team.
@else
Create a candidate account to save automotive jobs, set up alerts and track applications.
@endif

<x-mail::button :url="$actionUrl">
{{ $actionText }}
</x-mail::button>

Use this email address to register by **{{ $expires }}**. The link works for one account. Please keep it private.

If you weren’t expecting an invitation, you can ignore this email.

<x-slot:subcopy>
If the button doesn’t work, copy this link into your browser.

<span class="break-all">{{ $actionUrl }}</span>
</x-slot:subcopy>
</x-mail::message>
