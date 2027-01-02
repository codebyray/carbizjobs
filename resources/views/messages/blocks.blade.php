<x-employer.layout title="Blocked questions">
    <a class="em-link" href="{{ route('messages.index', ['folder' => 'questions']) }}">← Questions</a>
    <div class="em-heading">
        <div>
            <h1>Blocked questions</h1>
            <p>Blocks cover private questions across all companies on the employer account. Unblocking allows new questions only.</p>
        </div>
    </div>
    @forelse ($blocks as $block)
        <section class="em-card em-fields">
            <div class="em-row">
                <div class="min-w-0 flex-1 wrap-anywhere">
                    <h2>{{ $block->company?->user_id === $block->owner_id ? $block->company->name : 'Previous employer account' }} · {{ $block->label() }}</h2>
                    <p>{{ $block->isEmployer(auth()->user()) ? $block->candidateLabel().' · ' : '' }}Blocked {{ $block->closed_at->format('M j, Y') }}</p>
                </div>
                <form method="post" action="{{ route('messages.questions.unblock', $block) }}">
                    @csrf @method('DELETE')
                    <button class="em-btn">Unblock questions</button>
                </form>
            </div>
        </section>
    @empty
        <div class="em-card em-empty"><h2>No question blocks</h2></div>
    @endforelse
    {{ $blocks->links() }}
</x-employer.layout>
