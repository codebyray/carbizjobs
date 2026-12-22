<x-employer.layout title="Job offers">
    <div class="em-heading">
        <div>
            <h1>Job offers</h1>
            <p>Review private offer letters, response deadlines and decisions.</p>
        </div>
        @if (auth()->user()->can(['employer-portal', 'jobs.own.view', 'applications.own.update']))
            <a class="em-btn primary" href="{{ route('employer.applicants.index') }}"><flux:icon.inbox class="size-4"/> Open applicants</a>
        @endif
    </div>
    <nav class="em-tabs" aria-label="Offer status">
        <a href="{{ route('offers.index') }}" @unless ($pending) aria-current="page" @endunless>All offers</a>
        <a href="{{ route('offers.index', ['view' => 'pending']) }}" @if ($pending) aria-current="page" @endif>Awaiting response</a>
    </nav>
    <section class="em-card em-list">
        @forelse ($offers as $offer)
            @php
                $terms = $offer->terms;
                $sent = $viewer->id === $offer->owner_id;
            @endphp
            <a class="listing-line offer-row" href="{{ route('offers.show', $offer) }}">
                <span class="iv-date"><flux:icon.document-text class="size-6"/></span>
                <div class="em-main">
                    <strong>{{ $terms['title'] }}</strong>
                    <p>{{ $sent ? 'To '.$terms['candidate'].' · ' : '' }}{{ $terms['company'] }} · Version {{ $offer->revision }}</p>
                </div>
                <div class="iv-summary">
                    @include('offers.status', ['state' => $offer->state()])
                    <small>{{ $offer->state() === 'pending' ? 'Respond by '.\Carbon\CarbonImmutable::parse($terms['fields']['deadline'])->format('M j, Y') : 'Sent '.$offer->created_at->format('M j, Y') }}</small>
                </div>
                <flux:icon.chevron-right class="size-4"/>
            </a>
        @empty
            <div class="em-empty">
                <flux:icon.envelope-open class="size-8"/>
                <h2>{{ $pending ? 'No offers awaiting a response' : 'No job offers yet' }}</h2>
                @can('employer-portal')
                    <p>Prepare a letter from an application or an accepted connection in your recruiting pipeline.</p>
                    <a class="em-link" href="{{ route('employer.pipeline.index') }}">Open recruiting pipeline →</a>
                @else
                    <p>When an employer sends you an offer, you can review it and respond here.</p>
                @endcan
            </div>
        @endforelse
    </section>
    {{ $offers->links() }}
</x-employer.layout>
