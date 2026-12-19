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
            @if ($kind === 'partner') <span>via {{ $job->source->attribution ?: $job->source->name }}</span> @endif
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
            <h2>{{ $job->title }}</h2>
            <p>{{ $company }} · {{ $location }}</p>
            <div class="job-meta">
                <span>{{ $job->employmentType->name }}</span>
                <span>{{ $workplace }}</span>
                @if($pay)<span class="job-pay">{{ $pay }}</span>@endif
            </div>
            @if($job->summary)<p>{{ $job->summary }}</p>@endif
            @if($job->description)<p class="whitespace-pre-line">{{ $job->description }}</p>@endif
            @if($job->pay_notes && $job->pay_notes !== $pay)<p>{{ $job->pay_notes }}</p>@endif
            @if($kind === 'partner')<p>Listed via {{ $job->source->attribution ?: $job->source->name }}</p>@endif
            @if ($demo)
                <p class="demo-note">Sample listing for local preview. Applications are disabled.</p>
            @else
                <a class="board-button" href="{{ route('jobs.out', [$kind, $job->id]) }}" rel="noopener noreferrer" target="_blank">
                    {{ $job->link_type === \App\Enums\LinkType::Details ? 'View job details' : 'Apply now' }}
                    <flux:icon.arrow-up-right class="size-4"/>
                </a>
            @endif
        </div>
    </dialog>
</article>
