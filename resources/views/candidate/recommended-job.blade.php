@php
    $directJob = $job instanceof App\Models\JobListing;
    $target = [$directJob ? 'direct' : 'partner', $job->id];
    $remote = $job->workplace === App\Enums\Workplace::Remote;
    $place = $remote ? 'Remote · '.implode(', ', $job->eligible_states ?: ['US']) : implode(', ', array_filter([$job->city, $job->state_code]));
@endphp
<article class="recommended-job" data-impression="recommendations:{{ $job->id }}{{ $directJob ? '' : ':partner' }}">
    <div class="recommendation-summary">
        @if ($directJob && ! $job->is_confidential)
            <x-employer.logo :company="$job->employer"/>
        @else
            <span class="em-logo"><flux:icon.briefcase class="size-5"/></span>
        @endif
        <div class="em-main">
            <a class="em-link" href="{{ $job->publicUrl('recommendations') }}"><strong>{{ $job->title }}</strong></a>
            <p>{{ $directJob ? $job->publicCompanyName() : $job->company_name }} · {{ $place }}</p>
            @if ($directJob && $job->program_type)
                <span class="em-badge active">{{ \App\Support\AutomotiveDetails::PROGRAMS[$job->program_type] }}</span>
            @endif
            @unless ($directJob)
                <small>via {{ $job->source->attribution ?: $job->source->name }}</small>
            @endunless
            @unless ($compact)
                <p>{{ implode(' · ', array_filter([$job->employmentType->name, $remote ? null : $facets->options['workplace'][$job->workplace->value], $job->payLabel(), $job->published_at->diffForHumans()])) }}</p>
            @endunless
        </div>
    </div>
    <div class="match-summary">
        @if ($job->automotive_match)
            <x-job-match :fit="$job->automotive_match" :compact="$compact"/>
        @endif
        @if ($job->match_reasons && (! $compact || ! $job->automotive_match))
            <div class="match-reasons">
                <flux:icon.sparkles class="size-4 shrink-0"/>
                {{ implode(' · ', array_slice($job->match_reasons, 0, $compact ? 1 : 3)) }}
            </div>
        @endif
    </div>
    @unless ($compact)
        <div class="em-row">
            <x-board.compare-button :job="$job" :kind="$target[0]" class="em-btn"/>
            @if (auth()->user()->can(['jobs.saved.view', 'jobs.saved.create']))
                <form method="POST" action="{{ route('candidate.bookmark', $target) }}">
                    @csrf @method('PUT')
                    <input type="hidden" name="via" value="recommendations">
                    <button class="em-btn" aria-label="Save {{ $job->title }}"><flux:icon.bookmark class="size-4"/> Save</button>
                </form>
            @endif
            <form method="POST" action="{{ route('candidate.recommendations.dismiss', $target) }}">
                @csrf @method('PUT')
                <button class="em-btn" aria-label="Not interested in {{ $job->title }}">Not interested</button>
            </form>
        </div>
    @endunless
</article>
