<x-employer.layout title="Feature board">
    <div class="em-heading">
        <div>
            <h1>Feature board</h1>
            <p>Create entries from feedback tickets. Change their visibility or stage here.</p>
        </div>
        <a class="em-btn primary" href="{{ route('features.index') }}">View public board <flux:icon.arrow-up-right class="size-4"/></a>
    </div>
    @include('support.tabs')
    @include('support.feature-filters')
    @forelse ($ideas as $idea)
        <details class="em-card support-template" @if (old('editor') === (string) $idea->id) open @endif>
            <summary>
                <div>
                    <strong>{{ $idea->title }}</strong>
                    <small>{{ $idea->published ? 'Public' : 'Hidden' }} · {{ \App\Models\FeatureIdea::STAGES[$idea->stage] }} · {{ $idea->voters_count }} {{ Str::plural('vote', $idea->voters_count) }}</small>
                </div>
                <flux:icon.chevron-down class="size-4 ms-auto"/>
            </summary>
            <form class="em-fields" method="POST" action="{{ route('admin.support.features.update', $idea) }}"
                  data-confirm="Review visibility and remove any private details before saving. Changes to public entries appear immediately.">
                @csrf @method('PATCH')
                <input type="hidden" name="revision" value="{{ $idea->revision }}">
                <a class="em-link" href="{{ route('admin.support.index', ['queue' => 'feedback', 'feature' => $idea->id]) }}">{{ $idea->tickets_count }} linked {{ Str::plural('ticket', $idea->tickets_count) }} →</a>
                @include('support.feature-fields')
            </form>
        </details>
    @empty
        <div class="em-card em-empty">
            <h2>No matching entries</h2>
            <a class="em-link" href="{{ route('admin.support.index', ['queue' => 'feedback', 'kind' => 'idea']) }}">Review incoming suggestions →</a>
        </div>
    @endforelse
    {{ $ideas->links() }}
</x-employer.layout>
