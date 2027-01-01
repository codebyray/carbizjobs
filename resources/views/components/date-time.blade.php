@props(['id', 'label', 'name', 'value' => '', 'zone' => '', 'required' => true])
<div class="iv-input" x-data="interviewSlot" x-init="$nextTick(() => setup())" data-zone="{{ $zone }}">
    <label for="slot-{{ $id }}">{{ $label }}{{ $required ? '' : ' (optional)' }}</label>
    <input x-ref="slot" type="datetime-local" name="{{ $name }}" aria-label="{{ $label }}" value="{{ is_string($value) ? $value : '' }}" @required($required)>
    <div class="iv-slot" x-cloak>
        <input x-ref="text" type="text" id="slot-{{ $id }}" placeholder="MM/DD/YYYY HH:MM" aria-label="{{ $label }} date and time"
            autocomplete="off" inputmode="numeric" @input="type($event)" @keydown.backspace="backspace($event)" @required($required)>
        <select aria-label="{{ $label }} AM or PM" :value="period" @change="period = $el.value; sync()">
            <option>AM</option><option>PM</option>
        </select>
        <button type="button" class="em-btn primary" aria-label="Choose date and time for {{ strtolower($label) }}" aria-haspopup="dialog" @click="openPicker()">
            <flux:icon.calendar-days class="size-5"/>
        </button>
    </div>
    @include('interviews.picker', ['i' => $id])
</div>
