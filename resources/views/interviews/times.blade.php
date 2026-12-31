<fieldset>
    <legend class="em-label">Proposed start times</legend>
    <small>Offer up to three times in the selected time zone. Type month, day, year, hour and minute in order, or use the calendar.</small>
    @for ($i=0; $i<3; $i++)
        <div class="iv-input" x-data="interviewSlot" x-init="$nextTick(() => setup())" data-zone="{{ $meeting->timezone ?? '' }}">
            <label for="slot-{{ $i }}">Option {{ $i+1 }}{{ $i ? ' (optional)' : '' }}</label>
            <input x-ref="slot" type="datetime-local" name="slots[]" aria-label="Option {{ $i+1 }}" value="{{ is_string(old('slots.'.$i)) ? old('slots.'.$i) : '' }}" @required(!$i)>
            <div class="iv-slot" x-cloak>
                <input x-ref="text" type="text" id="slot-{{ $i }}" placeholder="MM/DD/YYYY HH:MM" aria-label="Option {{ $i+1 }} date and time"
                    autocomplete="off" inputmode="numeric" @input="type($event)" @keydown.backspace="backspace($event)" @required(!$i)>
                <select aria-label="Option {{ $i+1 }} AM or PM" :value="period" @change="period = $el.value; sync()">
                    <option>AM</option><option>PM</option>
                </select>
                <button type="button" class="em-btn primary" aria-label="Choose date and time for option {{ $i+1 }}" aria-haspopup="dialog" @click="openPicker()">
                    <flux:icon.calendar-days class="size-5"/>
                </button>
            </div>
            @include('interviews.picker')
        </div>
    @endfor
</fieldset>
