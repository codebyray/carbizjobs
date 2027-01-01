@php
    use App\Support\EarlyCareer;
@endphp
<section class="min-w-0 overflow-hidden rounded-2xl border border-slate-200 bg-white" aria-labelledby="training-heading">
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-sky-100 bg-sky-50 px-6 py-5 md:px-8">
        <h2 id="training-heading" class="flex items-center gap-2 text-xl font-bold">
            <flux:icon.academic-cap class="size-6 text-blue-700"/> Training and goals
        </h2>
        <span class="rounded-lg bg-blue-700 px-3 py-1 text-sm font-semibold text-white">{{ EarlyCareer::STAGES[$profile->career_stage] }}</span>
    </div>
    <div class="grid min-w-0 gap-5 p-6 md:p-8 [&:not(:has(*))]:hidden">
        @if ($profile->training_program || ($profile->show_school && $profile->school_name))
            <div>
                @if ($profile->training_program)<h3 class="text-lg font-bold">{{ $profile->training_program }}</h3>@endif
                @if ($profile->show_school && $profile->school_name)<p class="text-slate-600">{{ $profile->school_name }}</p>@endif
            </div>
        @endif
        @if ($profile->graduation_month || $profile->available_from || $profile->opportunity_types || $profile->schedule_preferences)
            <dl class="grid gap-4 sm:grid-cols-2">
                @foreach (['graduation_month' => ($profile->career_stage === 'student' || $profile->graduation_month > now()->format('Y-m')) ? 'Expected graduation' : 'Graduation', 'available_from' => 'Available from'] as $field => $label)
                    @if ($profile->$field)
                        <div>
                            <dt class="text-sm text-slate-600">{{ $label }}</dt>
                            <dd class="mt-1 font-semibold">{{ \Carbon\CarbonImmutable::createFromFormat('!Y-m', $profile->$field)->format('F Y') }}</dd>
                        </div>
                    @endif
                @endforeach
                @foreach (['opportunity_types' => ['Seeking', EarlyCareer::OPPORTUNITIES], 'schedule_preferences' => ['Schedule', EarlyCareer::SCHEDULES]] as $field => [$label, $options])
                    @if ($profile->$field)
                        <div>
                            <dt class="text-sm text-slate-600">{{ $label }}</dt>
                            <dd class="mt-1 font-semibold">{{ implode(' · ', Arr::only($options, $profile->$field)) }}</dd>
                        </div>
                    @endif
                @endforeach
            </dl>
        @endif
        @if ($profile->practical_skills)
            <div>
                <h3 class="font-bold">Practical skills</h3>
                <div class="mt-2 flex flex-wrap gap-2">
                    @foreach ($profile->tags('practical_skills') as $skill)
                        <span class="rounded-lg bg-sky-50 px-3 py-1 text-sm font-semibold text-sky-800">{{ $skill }}</span>
                    @endforeach
                </div>
            </div>
        @endif
        @if ($profile->certifications_in_progress)
            <div class="border-t border-slate-200 pt-4">
                <h3 class="flex items-center gap-2 font-bold"><flux:icon.clock class="size-4 text-slate-500"/> Certifications in progress</h3>
                <p class="mt-1 text-slate-600">{{ $profile->certifications_in_progress }}</p>
            </div>
        @endif
    </div>
</section>
