@php
    use App\Services\InterviewCalendarProvider;

    $providers = collect(InterviewCalendarProvider::NAMES)->filter(fn ($name, $key) => $connections->has($key) || InterviewCalendarProvider::configured($key));
@endphp
<section class="em-card em-fields iv-calendars" aria-labelledby="calendar-title">
    <div class="em-row">
        <flux:icon.calendar-days class="size-5"/>
        <h2 id="calendar-title">Connected calendars</h2>
        <span class="em-badge draft">Optional</span>
    </div>
    @if ($providers->isEmpty())
        <p>Google Calendar and Microsoft Outlook aren’t configured on this site. You can still set weekly hours and download confirmed interviews.</p>
    @else
        <p>Block busy times on your primary calendar, even when weekly hours are off. We check before booking, keep event details private and never change your calendar.</p>
        @foreach ($providers as $provider => $name)
            @php($connection = $connections->get($provider))
            <div class="em-row iv-provider">
                <div>
                    <strong>{{ $name }}</strong>
                    @if ($connection)
                        @if ($connection->failed_at || ! InterviewCalendarProvider::configured($provider))
                            <p role="status">{{ InterviewCalendarProvider::configured($provider) ? 'Check failed. Retry or reconnect before booking.' : 'Provider unavailable. Disconnect to continue booking.' }}</p>
                        @else
                            <p><span class="em-badge active">Connected</span> Last checked {{ $connection->checked_at?->diffForHumans() }}</p>
                        @endif
                    @endif
                </div>
                <div class="em-row">
                    @if (InterviewCalendarProvider::configured($provider))
                        @if ($connection)
                            <form method="post" action="{{ route('interviews.calendars.check', $provider) }}">
                                @csrf
                                <button class="em-btn compact" aria-label="Check {{ $name }}"><flux:icon.arrow-path class="size-4"/> Check now</button>
                            </form>
                        @endif
                        <form method="post" action="{{ route('interviews.calendars.connect', $provider) }}">
                            @csrf
                            <button class="em-btn compact primary" aria-label="{{ $connection ? 'Reconnect' : 'Connect' }} {{ $name }}">
                                <flux:icon.link class="size-4"/> {{ $connection ? 'Reconnect' : 'Connect' }}
                            </button>
                        </form>
                    @endif
                    @if ($connection)
                        <form method="post" action="{{ route('interviews.calendars.disconnect', $provider) }}"
                              data-confirm="Disconnect {{ $name }}? We’ll delete the saved access tokens and stop checking this calendar. Confirmed interviews will stay in place.">
                            @csrf @method('DELETE')
                            <button class="em-btn compact danger" aria-label="Disconnect {{ $name }}">Disconnect</button>
                        </form>
                    @endif
                </div>
            </div>
        @endforeach
    @endif
</section>
