<article x-data @if ($kind === 'direct') data-impression="search:{{ $job->id }}" @endif {{ $attributes->class(['job-card', 'feature-card' => $featured, 'job-row' => !$featured, 'highlighted' => $job->highlighted]) }}>
    <div class="company-icon" aria-hidden="true">
        @if($logo)
            <img src="{{ $logo }}" width="48" height="48" loading="lazy" decoding="async" alt="">
        @else
            {{ $initials }}
        @endif
    </div>
    <div class="job-info">
        <h3><a class="job-title" href="{{ $job->publicUrl() }}" aria-haspopup="dialog"
            @click="if (!$event.metaKey && !$event.ctrlKey && !$event.shiftKey && !$event.altKey) { $event.preventDefault(); $refs.details.showModal(); @if ($kind === 'direct') $wire.recordView({{ $job->id }}) @endif }">{{ $job->title }}</a></h3>
        <div class="company-name">
            @if ($companyUrl)
                <a class="company-link" href="{{ $companyUrl }}">{{ $company }}</a>
            @else
                {{ $company }}
            @endif
            @if ($featured || $job->highlighted || $job->bumped_at)
                <span class="paid-label">Promoted</span>
            @endif
            @if ($kind === 'partner')
                <span>via {{ $job->source->attribution ?: $job->source->name }}</span>
                @if ($job->source->isAffiliate()) <span class="paid-label">Sponsored</span> @endif
            @endif
        </div>
    </div>
    <div class="job-place"><flux:icon.map-pin/> <span>{{ $location }}
        @if ($job->distance_miles !== null)
            <span class="miles-away">· {{ $job->distance_miles < 1 ? 'Under 1 mi' : number_format($job->distance_miles, 1).' mi' }}</span>
        @endif
    </span></div>
    <div class="job-meta">
        <span>{{ $job->employmentType->name }}</span>
        @if ($job->workplace === \App\Enums\Workplace::Hybrid) <span>Hybrid</span> @endif
        @if ($pay) <span class="job-pay">{{ $pay }}</span> @endif
    </div>
    <time datetime="{{ $job->published_at->toAtomString() }}" title="{{ $job->published_at->format('M j, Y') }}">{{ $posted }}</time>
    @if (isset($job->is_saved) && auth()->user()->can($job->is_saved ? 'jobs.saved.delete' : 'jobs.saved.create'))
        <button type="button" class="job-save" aria-pressed="{{ $job->is_saved ? 'true' : 'false' }}"
            aria-label="{{ $job->is_saved ? 'Remove saved job' : 'Save job' }} · {{ $job->title }}"
            title="{{ $job->is_saved ? 'Remove saved job' : 'Save job' }}"
            wire:click="setSaved('{{ $kind }}', {{ $job->id }}, {{ $job->is_saved ? 'false' : 'true' }})" wire:loading.attr="disabled">
            <flux:icon.bookmark :variant="$job->is_saved ? 'solid' : 'outline'" class="size-5"/>
        </button>
    @else
        <flux:icon.arrow-up-right class="job-arrow"/>
    @endif
    <dialog wire:ignore.self class="board-dialog" x-ref="details" @click.self="$el.close()" aria-label="{{ $job->title }}">
        <div>
            <button type="button" class="dismiss" aria-label="Close" @click="$refs.details.close()"><flux:icon.x-mark/></button>
            @include('components.board.details')
            @if (isset($job->is_saved) && auth()->user()->can($job->is_saved ? 'jobs.saved.delete' : 'jobs.saved.create'))
                <button type="button" class="board-clear mt-4" wire:loading.attr="disabled"
                    wire:click="setSaved('{{ $kind }}', {{ $job->id }}, {{ $job->is_saved ? 'false' : 'true' }})">
                    {{ $job->is_saved ? 'Remove saved job' : 'Save job' }}
                </button>
            @endif
            <a class="board-clear mt-4 inline-block" href="{{ $job->publicUrl() }}">View listing</a>
            @if (auth()->user()?->can(['candidate-portal', 'applications.own.view']))
                <a class="board-clear mt-4 inline-block" rel="nofollow" href="{{ route('candidate.applications.track', [$kind, $job->id]) }}">Track application</a>
            @endif
        </div>
    </dialog>
</article>
