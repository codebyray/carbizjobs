<nav class="em-tabs overflow-y-hidden" aria-label="Support administration">
    @foreach (['index' => 'Queue', 'replies' => 'Saved replies', 'report' => 'Reports'] as $tab => $label)
        @continue($tab === 'report' && ! auth()->user()->can('reports.view'))
        <a href="{{ route('admin.support.'.$tab) }}" @if (request()->routeIs('admin.support.'.$tab)) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
