<flux:icon.scale class="size-5 text-[var(--blue)]"/>
<div class="em-main">
    <strong>Compare applicants @if ($items->isNotEmpty()) · {{ $items->count() }} of {{ \App\Services\ApplicantSelection::LIMIT }} @endif</strong>
    @if ($items->isEmpty())
        <p>Select two to four people for the same job using the Compare buttons below.</p>
    @else
        @php($job = $items->first()['listing'])
        <p>{{ $job->title }} · #{{ $job->id }}@if ($items->count() === 1) · Choose at least one more person @endif</p>
    @endif
</div>
@if ($items->isNotEmpty())
    <div class="compare-names">
        @foreach ($items as $key => $person)
            <button type="submit" name="remove" value="{{ $key }}" aria-label="Remove {{ $person['name'] }} from comparison">
                <span class="truncate">{{ $person['name'] }}</span><flux:icon.x-mark class="size-4 shrink-0"/>
            </button>
        @endforeach
    </div>
    <button type="submit" class="em-btn compact" name="clear" value="1">Clear</button>
    @if ($items->count() >= 2)
        <a class="em-btn primary" href="{{ route('employer.applicants.compare') }}">
            <flux:icon.scale class="size-4"/> Compare ({{ $items->count() }})
        </a>
    @endif
@endif
