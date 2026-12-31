<div class="iv-stack" x-data="{ automatic: @js($settings?->enabled && old('mode') === 'availability') }">
    @if ($settings?->enabled)
        <label>Scheduling method
            <select name="mode" @change="automatic = $el.value === 'availability'">
                <option value="manual">Propose specific times</option>
                <option value="availability" @selected(old('mode') === 'availability')>Let the candidate book from my availability</option>
            </select>
        </label>
        <div class="iv-callout" x-cloak x-show="automatic">
            <strong>Self-scheduling · Next 14 days</strong>
            <p>{{ \App\Services\InterviewTimes::zones()[$settings->timezone] }} · {{ $settings->notice }} hours’ notice · {{ $settings->buffer }} min gap</p>
            <p>Only this candidate can choose a time. Openings are checked again before booking.</p>
            <a class="em-link" href="{{ route('interviews.availability') }}" target="_blank" rel="noopener">Review availability ↗</a>
        </div>
    @else
        <p>Want to offer self-scheduling? <a class="em-link" href="{{ route('interviews.availability') }}">Set up weekly availability →</a></p>
    @endif
    <fieldset x-show="!automatic" :disabled="automatic" class="iv-stack">
        @isset($meeting)
            <p>{{ $zone }} · {{ $meeting->duration }} min</p>
        @else
            <label>Time zone
                <select name="timezone" required x-init="const zone = Intl.DateTimeFormat().resolvedOptions().timeZone; if (!$el.value && Array.from($el.options).some(o => o.value === zone)) $el.value = zone">
                    <option value="">Select your time zone</option>
                    @foreach (\App\Services\InterviewTimes::zones() as $zone=>$name)
                        <option value="{{ $zone }}" @selected(old('timezone', ($rescheduling ?? false) ? $previous->timezone : null) === $zone)>{{ $name }}</option>
                    @endforeach
                </select>
            </label>
        @endisset
        @include('interviews.times')
    </fieldset>
</div>
