<article x-data {{ $attributes->class(['job-card', 'feature-card' => $featured, 'job-row' => !$featured, 'highlighted' => $job->highlighted]) }}>
    <div class="company-icon" aria-hidden="true">
        @if($logo)
            <img src="{{ $logo }}" width="48" height="48" alt="">
        @else
            {{ $initials }}
        @endif
    </div>
    <div class="job-info">
        <h3><button class="job-title" type="button" @click="$refs.details.showModal()" aria-haspopup="dialog">{{ $job->title }}</button></h3>
        <div class="company-name">{{ $company }}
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
    <flux:icon.arrow-up-right class="job-arrow"/>
    <dialog class="board-dialog" x-ref="details" @click.self="$el.close()" aria-label="{{ $job->title }}">
        <div>
            <button type="button" class="dismiss" aria-label="Close" @click="$refs.details.close()"><flux:icon.x-mark/></button>
            @include('components.board.details')
        </div>
    </dialog>
</article>
