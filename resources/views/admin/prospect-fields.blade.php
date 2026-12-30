<div class="em-pair">
    <label>Company name<input name="name" maxlength="150" required value="{{ old('name', $prospect->name ?? '') }}" placeholder="Summit Motor Group"></label>
    <label>Contact name<input name="contact" maxlength="100" value="{{ old('contact', $prospect->contact ?? '') }}" placeholder="Hiring manager"></label>
</div>
<div class="em-pair">
    @isset($prospect)
        <label>Stage
            <select name="stage" required>
                @foreach ($stages as $value => $label)
                    @continue($value === 'registered')
                    <option value="{{ $value }}" @selected(old('stage', $prospect->stage) === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
    @else
        <label>Work email<input type="email" name="email" required maxlength="255" value="{{ old('email', $waitlist->email ?? '') }}" placeholder="name@company.com">
            <small>Used to match registrations. This address stays with the prospect.</small>
        </label>
    @endisset
    <label>Phone<input type="tel" name="phone" maxlength="40" value="{{ old('phone', $prospect->phone ?? '') }}"></label>
</div>
<div class="em-pair">
    <label>City<input name="city" maxlength="100" value="{{ old('city', $prospect->city ?? $filters['city'] ?? '') }}"></label>
    <label>State
        <select name="state">
            <option value="">Select a state</option>
            @foreach ($states as $code => $state)
                <option value="{{ $code }}" @selected(old('state', $prospect->state ?? $filters['state'] ?? '') === $code)>{{ $state }}</option>
            @endforeach
        </select>
    </label>
</div>
<label>Source<input name="source" maxlength="80" value="{{ old('source', $prospect->source ?? (isset($waitlist) ? 'Employer waitlist' : (isset($filters['state']) ? 'Regional search demand' : ''))) }}" placeholder="Trade show, referral or campaign"></label>
