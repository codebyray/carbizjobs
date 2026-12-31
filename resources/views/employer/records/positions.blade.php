<section class="em-card" id="record-positions">
    <h2><flux:icon.briefcase/> {{ $saved ? 'Positions' : 'Other positions at '.$company->name }}</h2>
    @forelse ($positions as $position)
        <a class="record-link" href="{{ $position['url'] }}">
            <span>
                <strong>{{ $position['listing']->title }}</strong>
                <small>{{ $position['listing']->employer->name }} · Job #{{ $position['listing']->id }} · {{ $position['type'] }}</small>
            </span>
            <flux:icon.chevron-right class="size-4 shrink-0"/>
        </a>
    @empty
        <p class="record-content">No positions yet. Add this candidate to the pipeline to start recruiting for a job.</p>
    @endforelse
</section>
