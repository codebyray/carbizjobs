@php
    use App\Models\InterviewAvailability;
    use App\Services\InterviewTimes;

    $host = auth()->user()->can(['employer-portal', 'jobs.own.view']);
    $defaults = $settings->exists ? $settings->hours : array_fill(1, 5, [['start' => '09:00', 'end' => '17:00']]);
    $hours = old('revision') !== null ? old('hours', []) : $defaults;
    $dates = old('revision') !== null ? old('exceptions', []) : $settings->exceptions;
    $dates = array_values(array_filter((array) $dates, 'is_string'));
@endphp
<x-employer.layout title="Interview availability">
    <div class="em-heading">
        <div>
            <h1>Interview availability</h1>
            <p>{{ $host ? 'Choose hours to offer when you invite someone to book an interview.' : 'See interview openings that fit your week. Employers can’t see your hours or dates off.' }}</p>
        </div>
    </div>
    @include('interviews.tabs', ['tab' => 'availability'])
    @include('interviews.calendars')
    <form class="iv-grid iv-availability" method="post" action="{{ route('interviews.availability.update') }}"
          data-confirm="Update your availability for open and future self-scheduling invitations? Confirmed appointments will stay in place.">
        @csrf @method('PUT')
        <input type="hidden" name="revision" value="{{ $settings->revision }}">
        <section class="em-card em-fields">
            <div class="em-row">
                <flux:icon.calendar-days class="size-5"/>
                <h2>Weekly hours</h2>
            </div>
            <div class="em-pair">
                <label>Weekly availability
                    <select name="enabled">
                        <option value="0">Off</option>
                        <option value="1" @selected(old('enabled', $settings->enabled))>On</option>
                    </select>
                </label>
                <label>Time zone
                    <select name="timezone" required x-data x-init="const zone = Intl.DateTimeFormat().resolvedOptions().timeZone; if (!$el.value && Array.from($el.options).some(o => o.value === zone)) $el.value = zone">
                        <option value="">Choose a time zone</option>
                        @foreach (InterviewTimes::zones() as $zone => $name)
                            <option value="{{ $zone }}" @selected(old('timezone', $settings->timezone) === $zone)>{{ $name }}</option>
                        @endforeach
                    </select>
                </label>
            </div>
            <p>Check the days you’re available. Add a second range for a break between shifts.</p>
            <div class="iv-week">
                @foreach (InterviewAvailability::DAYS as $day => $name)
                    @php($ranges = $hours[$day] ?? [])
                    <div class="iv-day" x-data="{ open: @js(!empty($ranges)), split: @js(isset($ranges[1])) }">
                        <label class="iv-toggle">
                            <input type="checkbox" x-model="open" @checked($ranges)> {{ $name }}
                        </label>
                        <span x-show="!open">Unavailable</span>
                        <div x-show="open" x-cloak>
                            @foreach ([0,1] as $index)
                                <div class="iv-range" @if ($index) x-show="split" @endif>
                                    @foreach (['start','end'] as $edge)
                                        @php($value = $ranges[$index][$edge] ?? ($edge === 'start' ? ($index ? '13:00' : '09:00') : '17:00'))
                                        @if ($edge === 'end')<span>to</span>@endif
                                        <input name="hours[{{ $day }}][{{ $index }}][{{ $edge }}]" type="time" aria-label="{{ $name }} {{ $edge }} {{ $index + 1 }}"
                                               value="{{ is_string($value) ? $value : '' }}" required :disabled="!open || ({{ $index }} === 1 && !split)">
                                    @endforeach
                                    @if ($index)
                                        <button type="button" class="em-btn compact" @click="split = false" aria-label="Remove second range for {{ $name }}"><flux:icon.minus class="size-4"/></button>
                                    @else
                                        <button type="button" class="em-btn compact" x-show="!split" @click="split = true" aria-label="Add second range for {{ $name }}"><flux:icon.plus class="size-4"/></button>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
        </section>
        <div class="iv-stack">
            <section class="em-card em-fields">
                <div class="em-row"><flux:icon.clock class="size-5"/><h2>Scheduling rules</h2></div>
                <label>Minimum advance notice
                    <select name="notice">
                        @foreach (InterviewAvailability::NOTICES as $notice)
                            <option value="{{ $notice }}" @selected(old('notice', $settings->notice) == $notice)>{{ $notice ? $notice.' '.Str::plural('hour', $notice) : 'No minimum' }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Gap between interviews
                    <select name="buffer">
                        @foreach (InterviewAvailability::BUFFERS as $gap)
                            <option value="{{ $gap }}" @selected(old('buffer', $settings->buffer) == $gap)>{{ $gap ? $gap.' minutes' : 'No gap' }}</option>
                        @endforeach
                    </select>
                </label>
                <p>With weekly hours enabled, the gap applies to busy times on connected calendars and Car Business Jobs interviews, including manual proposals.</p>
            </section>
            <section class="em-card em-fields" x-data="{ dates: @js($dates) }">
                <h2>Dates off</h2>
                <p>Skip entire days for vacations or other commitments.</p>
                <template x-for="(date, index) in dates" :key="index">
                    <div class="iv-day-off">
                        <input type="date" name="exceptions[]" required x-model="dates[index]" aria-label="Date off">
                        <button type="button" class="em-btn compact" @click="dates.splice(index, 1)" aria-label="Remove date"><flux:icon.minus class="size-4"/></button>
                    </div>
                </template>
                <button type="button" class="em-btn" @click="dates.push('')" :disabled="dates.length >= 30"><flux:icon.plus class="size-4"/> Add date off</button>
            </section>
            <section class="em-card em-fields">
                <p>{{ $host ? 'Self-scheduling is optional for each invitation. Turning off availability pauses booking on open invitations.' : 'Turning weekly hours off removes your weekly limits. Connected calendars still block busy times.' }} Your confirmed appointments won’t change.</p>
                <button class="em-btn primary"><flux:icon.check class="size-4"/> Save availability</button>
            </section>
        </div>
    </form>
</x-employer.layout>
