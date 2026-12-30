<nav class="em-tabs overflow-y-hidden" aria-label="Support administration">
    <a href="{{ route('admin.support.index', ['queue' => 'feedback']) }}" @if (request('queue') === 'feedback') aria-current="page" @endif>Feedback</a>
    @foreach (['index' => 'Queue', 'features' => 'Feature board', 'replies' => 'Saved replies', 'report' => 'Reports', 'automation' => 'Automations'] as $tab => $label)
        @continue($tab === 'report' && ! auth()->user()->can('reports.view'))
        @continue($tab === 'automation' && ! auth()->user()->can('settings.manage'))
        <a href="{{ route('admin.support.'.$tab) }}" @if (request()->routeIs('admin.support.'.$tab) && request('queue') !== 'feedback') aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
