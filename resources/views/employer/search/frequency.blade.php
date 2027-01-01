<label>Search alerts
    <select name="frequency">
        @foreach (\App\Models\CandidateSearch::FREQUENCIES as $value => $label)
            <option value="{{ $value }}" @selected($current === $value)>{{ $label }}</option>
        @endforeach
    </select>
</label>
<p class="text-sm">Get notified about new matches and changes to shared profile details. Instant searches run every minute. Daily and weekly alerts group changes since the last check.</p>
<a class="em-link text-sm" href="{{ route('notifications.preferences') }}">Manage email and inbox preferences →</a>
