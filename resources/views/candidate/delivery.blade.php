@php
    $topic = $topic ?? App\Enums\NoticeTopic::Matches;
    $mail = $topic->enabled(auth()->user(), 'mail');
    $inbox = $topic->enabled(auth()->user(), 'inbox');
@endphp
<p>
    @if ($mail)
        New matches go to {{ auth()->user()->email }}{{ $inbox ? ' and your notification inbox' : '' }}.
    @elseif ($inbox)
        New matches appear in your notification inbox only.
    @else
        Delivery is off. Enable email or inbox notifications for new matches.
    @endif
    <a class="em-link" href="{{ route('notifications.preferences') }}">Delivery preferences</a>
</p>
