<section class="support-contact">
    <flux:icon.lifebuoy class="size-7"/>
    <div>
        <h2>Still need help?</h2>
        <p>Send a private request to our support team.</p>
        <p><a class="em-link" href="{{ route('safety') }}">Trust &amp; Safety</a></p>
    </div>
    <a href="{{ route(auth()->user()?->hasVerifiedEmail() ? 'support.create' : 'guest.support.create') }}">Ask a question <flux:icon.arrow-right class="size-4"/></a>
</section>
