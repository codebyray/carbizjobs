@if ($until)
    <div class="pm-pause">
        <strong>Sending paused until {{ $until->format('M j, Y · H:i T') }}</strong>
        <p>You can read and report messages. Sending replies and new contact requests is temporarily disabled. <a href="{{ route('support.create', ['category' => 'messaging_appeal']) }}" class="em-link">Appeal messaging restriction</a></p>
    </div>
@endif
