<x-employer.layout title="Shared references">
    <div class="em-heading">
        <div>
            <h1>Shared references</h1>
            <p>For your hiring review only. Keep these statements private. Car Business Jobs does not verify the writer’s identity or employment.</p>
        </div>
    </div>
    @forelse ($shares as $grant)
        @php($reference = $grant->reference)
        <article class="em-card em-fields wrap-anywhere">
            <div class="em-row justify-between">
                <div>
                    <p class="em-kicker">{{ $grant->contact->company->name }}</p>
                    <h2><a class="em-link" href="{{ $reference->profile->url() }}">{{ $reference->profile->display_name }}</a></h2>
                </div>
                <span class="em-badge">Access until {{ $grant->expires_at->format('M j, Y') }}</span>
            </div>
            <strong>Reference from {{ $reference->statement['name'] }}</strong>
            @include('references.statement')
        </article>
    @empty
        <section class="em-card em-empty">
            <flux:icon.document-text class="size-8"/>
            <h2>No shared references</h2>
            <p>Connected candidates can share a written reference with you for a limited time.</p>
        </section>
    @endforelse
    {{ $shares->links() }}
</x-employer.layout>
