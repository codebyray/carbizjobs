@csrf
@method('PATCH')
<input type="hidden" name="action" value="{{ $action }}">
<input type="hidden" name="revision" value="{{ $event->revision }}">
<input type="hidden" name="version" value="{{ $guest->revision }}">
