<fieldset>
    <legend class="em-label">Proposed start times</legend>
    <small>Offer up to three times in the selected time zone. Type month, day, year, hour and minute in order, or use the calendar.</small>
    @for ($i=0; $i<3; $i++)
        <x-date-time :id="$i" :label="'Option '.($i+1)" name="slots[]" :zone="$meeting->timezone ?? ''" :value="old('slots.'.$i)" :required="!$i"/>
    @endfor
</fieldset>
