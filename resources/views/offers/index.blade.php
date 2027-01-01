<x-employer.layout title="Job offers">
    <div class="em-heading">
        <div>
            <h1>Job offers</h1>
            <p>Review private offer letters, response deadlines and decisions.</p>
        </div>
        <div class="em-row">
            <a class="em-btn" href="{{ route('hires.index') }}"><flux:icon.clipboard-document-check class="size-4"/> New hire workspace</a>
            @can('candidate-portal')
                <a class="em-btn primary" href="{{ route('offers.compare') }}"><flux:icon.scale class="size-4"/> Compare offers</a>
            @endcan
            @if (auth()->user()->can(['employer-portal', 'jobs.own.view', 'applications.own.update']))
                <a class="em-btn primary" href="{{ route('employer.applicants.index') }}"><flux:icon.inbox class="size-4"/> Open applicants</a>
            @endif
        </div>
    </div>
    <nav class="em-tabs iv-tabs" aria-label="Offer status">
        @foreach (['all' => 'All offers', 'pending' => 'Pending', 'accepted' => 'Accepted', 'hired' => 'Hired'] as $key => $label)
            <a href="{{ route('offers.index', $key === 'all' ? [] : ['view' => $key]) }}" @if ($filter === $key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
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
                    @if ($offer->newHire?->candidate_withdrew_at)
                        <span class="em-badge rejected">Withdrew before starting</span>
                    @elseif ($offer->newHire?->started())
                        <span class="em-badge active">Start confirmed</span>
                    @else
                        @include('offers.status', ['state' => $offer->state()])
                    @endif
                    <small>{{ match ($offer->state()) {
                        'pending' => 'Respond by '.\Carbon\CarbonImmutable::parse($terms['fields']['deadline'])->format('M j, Y'),
                        'hired' => $offer->newHire?->candidate_withdrew_at ? 'Onboarding closed' : 'Hired '.$offer->hired_at->setTimezone($terms['fields']['zone'])->format('M j, Y'),
                        'accepted' => $sent ? 'Review hire →' : 'Awaiting employer confirmation',
                        default => 'Sent '.$offer->created_at->format('M j, Y'),
                    } }}</small>
                </div>
                <flux:icon.chevron-right class="size-4"/>
            </a>
        @empty
            <div class="em-empty">
                <flux:icon.envelope-open class="size-8"/>
                <h2>{{ match ($filter) {
                    'pending' => 'No offers awaiting a response', 'accepted' => 'No accepted offers awaiting hiring confirmation',
                    'hired' => 'No confirmed hires yet', default => 'No job offers yet',
                } }}</h2>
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
