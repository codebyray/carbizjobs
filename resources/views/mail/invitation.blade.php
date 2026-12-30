<x-mail::message eyebrow="Early access" preheader="Your invitation to Car Business Jobs is ready.">
# You’re invited to Car Business Jobs

@if ($role === 'employer')
Create an employer account to post automotive jobs and manage applications with your hiring team.

@if ($founding ?? false)
We’d also like to invite you to apply for the **Founding Employer program**. After your company is approved, open Companies in your dashboard to apply. Eligible employers on Free can receive a founding badge and 90 days of Pro with monthly promotion credits and no automatic billing.

Places are limited. This invitation does not reserve a place or guarantee approval.
@endif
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
