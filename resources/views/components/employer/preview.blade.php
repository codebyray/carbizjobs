<article class="em-card em-preview">
    @if ($logo)
        <img src="{{ $logo }}" alt="" class="em-logo">
    @else
        <span class="em-logo" aria-hidden="true">{{ $initials }}</span>
    @endif
    @include('components.board.details')
</article>
