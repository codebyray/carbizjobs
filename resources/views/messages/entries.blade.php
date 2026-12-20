@foreach ($entries as $entry)
    @php($mine = $entry->sender_id === $viewer->id)
    <article @class(['pm-entry', 'mine' => $mine]) data-message="{{ $entry->id }}" @if (!$mine && !$entry->read_at) data-unread @endif>
        <div>{{ $entry->body }}</div>
        <small>{{ $mine ? 'You' : 'Received' }} · <time datetime="{{ $entry->created_at->toAtomString() }}">{{ $entry->created_at->format('M j, Y · H:i T') }}</time></small>
    </article>
@endforeach
