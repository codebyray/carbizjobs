@php
    $retry = $errors->any() && old('plan_for') == $hire->getKey() && old('version') == $hire->version && old('revision') == $hire->first_day_revision;
    $input = fn ($key, $default = null) => $retry && is_string(old($key)) ? old($key) : ($default ?? $plan[$key] ?? '');
@endphp
<details class="hire-expander" @if ($retry || (!$published && $plan)) open @endif>
    <summary class="em-btn {{ $published ? '' : 'primary' }}"><flux:icon.pencil-square class="size-4"/> {{ $published ? 'Edit first-day plan' : ($plan ? 'Review updated plan' : 'Prepare first-day plan') }}</summary>
    <form class="em-fields mt-4 rounded-xl bg-[var(--soft)]" method="post" action="{{ route('hires.first-day', $hire) }}"
          data-confirm="Share this schedule and instructions with {{ $terms['candidate'] }}? They’ll need to acknowledge this version.">
        @csrf @method('PATCH')
        <input type="hidden" name="plan_for" value="{{ $hire->getKey() }}">
        <input type="hidden" name="version" value="{{ $hire->version }}">
        <input type="hidden" name="revision" value="{{ $hire->first_day_revision }}">
        <input type="hidden" name="action" value="share">
        @if (!$published && $plan)
            <p>Start details changed. Check the previous instructions below before sharing them again.</p>
        @endif
        <div>
            <strong>{{ $hire->startDay()->format('D, M j, Y') }} · {{ \App\Support\UsTimeZones::options()[$zone] ?? $zone }}</strong>
            <p>{{ $details['location'] }}</p>
        </div>
        <div class="em-pair">
            <label>Arrival time<input type="time" required name="arrival_time" value="{{ $input('arrival_time', $arrival?->format('H:i')) }}"></label>
            <label>End time<input type="time" required name="end_time" value="{{ $input('end_time', $finish?->format('H:i')) }}"></label>
        </div>
        <label class="em-check"><input type="checkbox" name="overnight" value="1" @checked($retry ? old('overnight') : $overnight)> Shift ends the next day</label>
        <label>Arrival instructions
            <textarea name="arrival" required maxlength="1000" rows="3" placeholder="Where to park, which entrance to use and who to ask for">{{ $input('arrival') }}</textarea>
        </label>
        <label>First-day schedule
            <textarea name="schedule" required maxlength="2000" rows="4" placeholder="Include orientation, breaks and time with a mentor.">{{ $input('schedule') }}</textarea>
        </label>
        @foreach (['dress' => ['Dress code', 'Uniform and footwear'], 'bring' => ['What to bring', 'Tools, equipment or other supplies'], 'provided' => ['Equipment provided', 'Tools and gear available at the shop']] as $key => [$label, $hint])
            <label>{{ $label }} (optional)
                <textarea name="{{ $key }}" maxlength="{{ $key === 'dress' ? 500 : 1000 }}" rows="2" placeholder="{{ $hint }}">{{ $input($key) }}</textarea>
            </label>
        @endforeach
        <small>Only include first-day logistics. Keep sensitive employee records in your HR system.</small>
        <button class="em-btn primary"><flux:icon.paper-airplane class="size-4"/> {{ $published ? 'Share updated plan' : 'Share first-day plan' }}</button>
    </form>
</details>
