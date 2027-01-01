@props(['profile'])
@if ($profile->career_stage)
    <div class="grid gap-1 rounded-xl bg-[var(--soft,#f0f7ff)] p-3 text-sm wrap-anywhere">
        <strong class="flex items-center gap-2"><flux:icon.academic-cap class="size-4 shrink-0"/> {{ \App\Support\EarlyCareer::STAGES[$profile->career_stage] }}</strong>
        @if ($profile->training_program)<span>{{ $profile->training_program }}</span>@endif
        @if ($profile->opportunity_types)
            <span>{{ implode(' · ', Arr::only(\App\Support\EarlyCareer::OPPORTUNITIES, $profile->opportunity_types)) }}</span>
        @endif
    </div>
@endif
