@php($origin = \App\Services\SourcingAttribution::origin($profile->id, $company->id, $suggestedJob->id ?? null))
<article class="shortlist-entry">
    @if ($profile->photo)
        <img class="size-14 rounded-full" src="{{ route('candidates.photo', $profile->handle) }}" alt="" loading="lazy">
    @else
        <span class="shortlist-initials">{{ $profile->initials() }}</span>
    @endif
    <div class="min-w-0">
        @if ($bulk)
            <label class="talent-select"><input type="checkbox" form="bulk-shortlist" name="picked[]" value="{{ $profile->id }}" x-model="picked"> Select<span class="sr-only">{{ $profile->display_name }}</span></label>
        @endif
        <h3><a class="em-link" href="{{ $profile->url().'?origin='.urlencode($origin) }}">{{ $profile->display_name }} <flux:icon.arrow-up-right class="inline size-4"/></a></h3>
        <strong>{{ $profile->headline }}</strong>
        <x-employer.portfolio-link :count="$profile->portfolio_projects_count" :url="$profile->url().'?origin='.urlencode($origin)"/>
        <p class="text-sm">{{ implode(' · ', array_filter([$profile->location(), \App\Models\CandidateProfile::AVAILABILITY[$profile->availability] ?? null, \App\Models\CandidateProfile::WORKPLACES[$profile->workplace] ?? null])) }}</p>
        @if ($profile->career_stage)
            <div class="mt-3"><x-early-career-summary :profile="$profile"/></div>
            <div class="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-sm">
                @foreach (['graduation_month'=>'Graduation', 'available_from'=>'Available from'] as $field=>$label)
                    @if ($profile->$field)<span>{{ $label }} · {{ \Carbon\CarbonImmutable::createFromFormat('!Y-m', $profile->$field)->format('M Y') }}</span>@endif
                @endforeach
                @if ($profile->schedule_preferences)
                    <span>{{ implode(' · ', Arr::only(\App\Support\EarlyCareer::SCHEDULES, $profile->schedule_preferences)) }}</span>
                @endif
            </div>
            @if ($profile->practical_skills)<p class="mt-2 text-sm"><strong>Practical skills</strong> · {{ Str::limit($profile->practical_skills, 140) }}</p>@endif
        @endif
        @isset($profile->match_reasons)
            <div class="mt-3 rounded-lg bg-[var(--subtle)] p-3 text-sm">
                <strong>Why this match</strong>
                <ul class="mt-1 list-disc ps-5">
                    @foreach ($profile->match_reasons as $reason)
                        <li>{{ $reason }}</li>
                    @endforeach
                </ul>
            </div>
        @endisset
        <x-credential-badges :certificates="$profile->certifications->where('document_reviewed', true)"/>
        @php($reported = $profile->certifications->where('document_reviewed', false))
        @if ($reported->isNotEmpty())
            <p class="mt-2 text-sm"><strong>Self-reported certifications</strong> · {{ Str::limit($reported->pluck('shared_label')->join(', '), 140) }}</p>
        @endif
        @foreach (\App\Actions\SearchCandidates::FIELDS as $key => $label)
            @if ($profile->$key)
                <p class="mt-2 text-sm"><strong>{{ $label }}</strong> · {{ Str::limit($profile->$key, 140) }}</p>
            @endif
        @endforeach
    </div>
    <div class="shortlist-actions">
        <x-board.save-candidate :profile="$profile" :company-id="$company->id" :origin="$origin" compact/>
        <x-employer.pool-button :profile="$profile" :company-id="$company->id" :origin="$origin"/>
        <x-employer.invite-button :profile="$profile" :targets="$inviteTargets" :company-id="$company->id" :job-id="$suggestedJob?->id ?? null" :origin="$origin"/>
        @include('contacts.trigger')
        <small>Updated {{ $profile->updated_at->diffForHumans() }}</small>
    </div>
</article>
