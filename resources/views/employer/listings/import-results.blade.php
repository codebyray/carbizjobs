<x-employer.layout title="Import results">
    <a class="em-link" href="{{ route('employer.imports.index') }}">← Import jobs</a>
    <div class="em-heading">
        <div>
            <h1>Import #{{ $batch->id }}</h1>
            <p>{{ $batch->employer->name }} · {{ $batch->created_at->format('M j, Y · H:i') }} UTC</p>
        </div>
        <div class="em-row">
            <a class="em-btn" href="{{ route('employer.listings.index', ['status' => 'draft']) }}">View all drafts</a>
            @if ($batch->created_count)
                <a class="em-btn primary" href="{{ route('employer.listings.health', ['import' => $batch->id]) }}">Manage this import</a>
            @endif
        </div>
    </div>
    <div class="em-stats">
        <div>Total jobs<strong>{{ $batch->created_count + $batch->invalid_count + $batch->duplicate_count }}</strong></div>
        <div>Drafts created<strong>{{ $batch->created_count }}</strong></div>
        <div>Invalid<strong>{{ $batch->invalid_count }}</strong></div>
        <div>Duplicates<strong>{{ $batch->duplicate_count }}</strong></div>
    </div>
    <section class="portal-section">
        <header class="portal-section-title"><h2><flux:icon.briefcase class="size-5"/> Imported jobs</h2></header>
        <p class="border-b border-[var(--stroke)] p-5">Review each draft, then submit individually or in batches from Listing health.</p>
        @forelse ($listings as $job)
            <a class="listing-line flex-wrap" href="{{ route('employer.listings.show', $job) }}">
                <div class="em-main">
                    <strong>{{ $job->title }}</strong>
                    <p>{{ $job->city ? $job->city.', '.$job->state_code : 'Remote' }} @if ($job->payLabel()) · {{ $job->payLabel() }} @endif</p>
                </div>
                <span class="em-badge {{ $job->effectiveStatus()->value }}">{{ $job->effectiveStatus()->label() }}</span>
                <flux:icon.chevron-right class="size-4"/>
            </a>
        @empty
            <p class="p-5">No listings remain from this import.</p>
        @endforelse
        @if ($listings->hasPages()) <div class="p-5">{{ $listings->links() }}</div> @endif
    </section>
</x-employer.layout>
