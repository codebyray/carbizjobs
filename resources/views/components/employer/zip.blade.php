@props(['model', 'required' => false])
<div x-data="zipLookup(@js(url('/locations')), @js(old('zip_code', $model->zip_code) ?? ''))" class="em-pair">
    <label>ZIP code{{ $required ? '' : ' (optional)' }}
        <input name="zip_code" x-model="zip" @input.debounce.250ms="lookup()" inputmode="numeric" autocomplete="postal-code"
            pattern="[0-9]{5}" maxlength="5" placeholder="80202" @required($required)>
    </label>
    <div>
        <span class="em-label">City and state</span>
        <output aria-live="polite" x-text="place || 'Enter a U.S. ZIP code'"></output>
    </div>
</div>
