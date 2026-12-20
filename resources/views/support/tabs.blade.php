<nav class="em-tabs overflow-y-hidden" aria-label="Support administration">
    @foreach (['index' => 'Queue', 'replies' => 'Saved replies', 'report' => 'Reports', 'automation' => 'Automations'] as $tab => $label)
        @continue($tab === 'report' && ! auth()->user()->can('reports.view'))
        @continue($tab === 'automation' && ! auth()->user()->can('settings.manage'))
        <a href="{{ route('admin.support.'.$tab) }}" @if (request()->routeIs('admin.support.'.$tab)) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
