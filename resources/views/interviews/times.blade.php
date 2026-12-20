<fieldset>
    <legend class="em-label">Proposed start times</legend>
    <small>Offer up to three times in the selected time zone.</small>
    @for ($i=0; $i<3; $i++)
        <label class="iv-input">
            <span>Option {{ $i+1 }}{{ $i ? ' (optional)' : '' }}</span>
            <input type="datetime-local" name="slots[]" value="{{ is_string(old('slots.'.$i)) ? old('slots.'.$i) : '' }}" @required(!$i)>
        </label>
    @endfor
</fieldset>
