<x-board.layout>
    <x-slot:head>
        <x-board.meta title="Feature requests" description="Suggest improvements and vote on ideas for Car Business Jobs." :canonical="route('features.index')" :indexable="false"/>
    </x-slot:head>
    <main>
        <section class="board-hero" style="--hero-image: url('{{ asset('images/automotive.webp') }}')">
            <div class="board-wrap">
                <h1>Feature requests</h1>
                <p>Vote for the ideas that would help you find work or hire your next teammate.</p>
                <button type="button" class="board-button mt-5" data-feedback-open="idea" aria-haspopup="dialog">
                    <flux:icon.light-bulb class="size-5"/> Suggest a feature
                </button>
            </div>
        </section>
        <div class="board-wrap support-public">
            <div class="employer">
                @if ($errors->any())<x-portal-toast :error="true" :message="$errors->first()"/>@endif
                @include('support.feature-filters')
                @forelse ($ideas as $idea)
                    <article class="em-card em-fields" id="feature-{{ $idea->id }}">
                        <div class="em-row">
                            <div class="grow basis-80 min-w-0">
                                <div class="em-kicker">{{ \App\Models\FeatureIdea::STAGES[$idea->stage] }}</div>
                                <h2>{{ $idea->title }}</h2>
                                <p class="mt-2 whitespace-pre-line">{{ $idea->summary }}</p>
                            </div>
                            <div class="grid justify-items-center gap-2 min-w-32">
                                <strong>{{ $idea->voters_count }} {{ Str::plural('vote', $idea->voters_count) }}</strong>
                                @if ($idea->acceptingVotes() || $idea->voted)
                                    @guest
                                        <a class="em-btn primary" href="{{ route('login') }}">Sign in to vote</a>
                                    @else
                                        @if (auth()->user()->hasVerifiedEmail())
                                            <form action="{{ route('features.vote', $idea) }}" method="POST">
                                                @csrf @method($idea->voted ? 'DELETE' : 'PUT')
                                                <button type="submit" @class(['em-btn', 'primary' => ! $idea->voted]) aria-pressed="{{ $idea->voted ? 'true' : 'false' }}">
                                                    <flux:icon.hand-thumb-up class="size-4"/> {{ $idea->voted ? 'Remove vote' : 'Vote' }}
                                                </button>
                                            </form>
                                        @else
                                            <a href="{{ route('verification.notice') }}" class="em-link">Verify email to vote</a>
                                        @endif
                                    @endguest
                                @else
                                    <small>Voting closed</small>
                                @endif
                            </div>
                        </div>
                    </article>
                @empty
                    <div class="em-card em-empty">
                        <flux:icon.light-bulb class="size-6"/>
                        <h2>{{ array_filter($filters) ? 'No matching requests' : 'No requests published yet' }}</h2>
                        <p>Our team reviews suggestions privately and publishes a summary of selected ideas here.</p>
                        <button type="button" class="em-btn primary" data-feedback-open="idea">Share your idea</button>
                    </div>
                @endforelse
                {{ $ideas->links() }}
            </div>
        </div>
    </main>
</x-board.layout>
