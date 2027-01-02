<article x-data data-impression="search:{{ $job->id }}{{ $kind === 'partner' ? ':partner' : '' }}" {{ $attributes->class(['job-card', 'feature-card' => $featured, 'job-row' => !$featured, 'highlighted' => $job->highlighted]) }}>
    <div class="company-icon" aria-hidden="true">
        @if($logo)
            <img src="{{ $logo }}" width="48" height="48" loading="lazy" decoding="async" alt="">
        @else
            {{ $initials }}
        @endif
    </div>
    <div class="job-info">
        <h3><a class="job-title" href="{{ $job->publicUrl() }}" aria-haspopup="dialog"
            @click="if (!$event.metaKey && !$event.ctrlKey && !$event.shiftKey && !$event.altKey) { $event.preventDefault(); $refs.details.showModal(); $wire.recordView({{ $job->id }}, '{{ $kind }}') }">{{ $job->title }}</a></h3>
        <div class="company-name">
            @if ($companyUrl)
                <a class="company-link" href="{{ $companyUrl }}">{{ $company }}</a>
                @if ($job->employer->is_business_verified ?? false)<x-business-badge/>@endif
                @if ($job->employer->is_founding ?? false)<x-founding-badge/>@endif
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
        @if ($fit)<x-job-match :fit="$fit" compact/>@endif
    </div>
    <div class="job-place"><flux:icon.map-pin/> <span>{{ $location }}
        @if ($job->distance_miles !== null)
            <span class="miles-away">· {{ $job->distance_miles < 1 ? 'Under 1 mi' : number_format($job->distance_miles, 1).' mi' }}</span>
        @endif
    </span></div>
    <div class="job-meta">
        <span>{{ $job->employmentType->name }}</span>
        @if ($job->program_type ?? null)<span>{{ \App\Support\AutomotiveDetails::PROGRAMS[$job->program_type] }}</span>@endif
        @if ($job->workplace === \App\Enums\Workplace::Hybrid) <span>Hybrid</span> @endif
        @if ($pay) <span class="job-pay">{{ $pay }}</span> @endif
    </div>
    <div class="job-quick-actions">
        <time datetime="{{ $job->published_at->toAtomString() }}" title="{{ $job->published_at->format('M j, Y') }}">{{ $posted }}</time>
        <x-board.compare-button :job="$job" :kind="$kind"/>
    </div>
    @if (isset($job->is_saved) && auth()->user()->can($job->is_saved ? 'jobs.saved.delete' : 'jobs.saved.create'))
        <button type="button" class="job-save" aria-pressed="{{ $job->is_saved ? 'true' : 'false' }}"
            aria-label="{{ $saveLabel }} · {{ $job->title }}"
            title="{{ $saveLabel }}"
            wire:click="setSaved('{{ $kind }}', {{ $job->id }}, {{ $job->is_saved ? 'false' : 'true' }})" wire:loading.attr="disabled">
            <flux:icon.bookmark :variant="$job->is_saved ? 'solid' : 'outline'" class="size-5"/>
        </button>
    @else
        <flux:icon.arrow-up-right class="job-arrow"/>
    @endif
    <dialog wire:ignore.self class="board-dialog" x-ref="details" @close="$el.querySelector('.portal-toast')?.remove()" @click.self="$el.close()" aria-label="{{ $job->title }}">
        <div>
            <button type="button" class="dismiss" aria-label="Close" @click="$refs.details.close()"><flux:icon.x-mark/></button>
            @include('components.board.details')
            <div class="preview-actions" role="group" aria-label="Job actions">
                <a @class(['job-action', 'preview-view', 'is-primary' => $demo]) href="{{ $job->publicUrl() }}">
                    <flux:icon.document-text class="size-4"/> View listing
                </a>
                @if (isset($job->is_saved) && auth()->user()->can($job->is_saved ? 'jobs.saved.delete' : 'jobs.saved.create'))
                    <x-board.save-button :saved="$job->is_saved" :label="$saveLabel" type="button" wire:loading.attr="disabled"
                        wire:click="setSaved('{{ $kind }}', {{ $job->id }}, {{ $job->is_saved ? 'false' : 'true' }})"/>
                @endif
                @if (auth()->user()?->can(['candidate-portal', 'applications.own.view']))
                    <a class="job-action" rel="nofollow" href="{{ route('candidate.applications.track', [$kind, $job->id]) }}">
                        <flux:icon.clipboard-document-list class="size-4"/> Track application
                    </a>
                @endif
                <x-board.compare-button :job="$job" :kind="$kind" class="job-action"/>
                @if ($companyUrl && !$demo)
                    <x-board.express-interest :company="$job->employer" :job="$job"/>
                    <x-board.ask-employer :company="$job->employer" :job="$job"/>
                @endif
                <x-board.report-link :job="$job" :kind="$kind"/>
            </div>
        </div>
    </dialog>
</article>
