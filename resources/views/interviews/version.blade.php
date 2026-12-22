@csrf
@method('PATCH')
<input type="hidden" name="action" value="{{ $operation }}">
<input type="hidden" name="version" value="{{ $meeting->management_revision }}">
<input type="hidden" name="revision" value="{{ $meeting->revision }}">
