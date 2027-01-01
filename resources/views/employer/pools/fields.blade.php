<label>Tags
    <input name="tags" type="text" maxlength="340" value="{{ implode(', ', $item?->tags ?? []) }}" placeholder="Diesel, night shift, relocation">
    <small>Separate up to 10 tags with commas.</small>
</label>
<label>{{ isset($general) ? 'Owner note' : 'Team note' }}
    <textarea name="note" rows="3" maxlength="2000" placeholder="Skills, interests or next steps for the team">{{ $item?->note }}</textarea>
    <small>Keep notes job-related. Anyone with access to this entry can read them.</small>
</label>
