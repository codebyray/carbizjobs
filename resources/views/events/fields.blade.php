@csrf
<input type="hidden" name="revision" value="{{ $event->revision }}">
<input type="hidden" name="entry" value="{{ $entry?->id ?? 0 }}">
<input type="hidden" name="version" value="{{ $entry?->version ?? 0 }}">
<input type="hidden" name="action" value="{{ $action }}">
