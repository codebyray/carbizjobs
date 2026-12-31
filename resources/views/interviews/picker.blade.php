<dialog x-ref="picker" class="iv-picker" aria-labelledby="picker-{{ $i }}" @click.self="$el.close()">
    <div>
        <header>
            <h2 id="picker-{{ $i }}">Choose date and time</h2>
            <button type="button" aria-label="Close" @click="$refs.picker.close()"><flux:icon.x-mark class="size-5"/></button>
        </header>
        <div class="iv-month">
            <button type="button" aria-label="Previous month" @click="move(-1)"><flux:icon.chevron-left class="size-4"/></button>
            <strong x-text="title" aria-live="polite"></strong>
            <button type="button" aria-label="Next month" @click="move(1)"><flux:icon.chevron-right class="size-4"/></button>
        </div>
        <div class="iv-picker-days">
            @foreach (['Su','Mo','Tu','We','Th','Fr','Sa'] as $day)
                <span>{{ $day }}</span>
            @endforeach
            <template x-for="day in calendar" :key="day.key">
                <button type="button" :style="{ gridColumn: day.column }" :aria-label="day.label" :aria-pressed="selected === day.key"
                    :disabled="today && day.key < today" :data-day="day.key" x-text="day.number" @click="selected = day.key"></button>
            </template>
        </div>
        <div class="iv-clock">
            <label>Hour
                <select x-model="hour">
                    @for ($h=1; $h<=12; $h++)<option>{{ sprintf('%02d', $h) }}</option>@endfor
                </select>
            </label>
            <label>Minute
                <select x-model="minute">
                    @for ($m=0; $m<60; $m++)<option>{{ sprintf('%02d', $m) }}</option>@endfor
                </select>
            </label>
            <label>AM / PM
                <select x-model="meridiem"><option>AM</option><option>PM</option></select>
            </label>
        </div>
        <small x-text="zone || 'Choose a time zone on the interview form'"></small>
        <footer>
            <button type="button" class="em-btn" @click="$refs.picker.close()">Cancel</button>
            <button type="button" class="em-btn primary" :disabled="!selected || selected < today" @click="apply()">Use date and time</button>
        </footer>
    </div>
</dialog>
