<x-support-layout :guest="true" title="Access your request">
    <section class="em-card em-fields support-access">
        <flux:icon.envelope class="size-8 text-sky-600"/>
        @if ($valid)
            <h1>{{ $ticket->verified_at ? 'Open your support request' : 'Confirm your support request' }}</h1>
            <p>Continue to {{ $ticket->number() }}. @unless ($ticket->verified_at) This will send your request to our team. @endunless If you didn’t request support, close this page.</p>
            <form method="POST" action="{{ request()->fullUrl() }}">
                @csrf
                <button class="em-btn primary" type="submit">{{ $ticket->verified_at ? 'View conversation' : 'Confirm and send' }} <flux:icon.arrow-right class="size-4"/></button>
            </form>
        @else
            <h1>{{ request()->routeIs('guest.support.access') ? 'This link is no longer valid' : 'Check your email' }}</h1>
            <p>Use the link sent to your email to open your private request. Links expire after {{ config('support.guest_link_minutes') }} minutes and can only be used once.</p>
            <form method="POST" class="support-stack" action="{{ route('guest.support.resend', $ticket) }}">
                @csrf
                <label>Need a new link? Enter the original email address.
                    <input type="email" autocomplete="email" name="email" required maxlength="254" placeholder="you@example.com">
                </label>
                <button class="em-btn primary" type="submit">Send a new link</button>
            </form>
        @endif
    </section>
</x-support-layout>
