@php
    $frequencies = ['instant' => 'Instant', 'daily' => 'Daily', 'weekly' => 'Weekly'];
    $selectedFrequency = $alert->frequency ?? 'weekly';
    if ($following) {
        $frequencies['paused'] = 'Paused';
        $selectedFrequency = $alert->is_enabled ? $selectedFrequency : 'paused';
    } else {
        $selectedFrequency = old('frequency', $selectedFrequency);
    }
    $zone = $following ? $alert->timezone : old('timezone', $alert->timezone);
@endphp
<div class="grid min-w-0 gap-4" x-data="{ frequency: @js($selectedFrequency) }">
    <label>Alert frequency
        <select name="frequency" x-model="frequency">
            @foreach ($frequencies as $key => $label)
                <option value="{{ $key }}" @selected($selectedFrequency === $key)>{{ $label }}</option>
            @endforeach
        </select>
    </label>
    <p x-show="frequency === 'instant'" x-cloak>We check every minute for new listings and eligible imports. Matches from the same check arrive together.</p>
    <div x-show="frequency === 'daily' || frequency === 'weekly'" class="grid min-w-0 gap-2">
        <div class="em-pair">
            <label>Preferred time (optional)
                <input type="time" name="delivery_time" value="{{ $following ? $alert->delivery_time : old('delivery_time', $alert->delivery_time) }}">
            </label>
            <label>Time zone
                <select name="timezone" @unless ($zone) x-init="const local = Intl.DateTimeFormat().resolvedOptions().timeZone; if (Array.from($el.options).some(option => option.value === local)) $el.value = local" @endunless>
                    @foreach (App\Support\UsTimeZones::options() as $key => $label)
                        <option value="{{ $key }}" @selected($zone === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
        </div>
        <p>Leave the time blank for automatic scheduling. <span x-show="frequency === 'weekly'">Weekly alerts start in one week.</span></p>
    </div>
</div>
